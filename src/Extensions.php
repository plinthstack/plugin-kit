<?php
/**
 * Finds the packages that give the kit templates and plugin-kit.json keys.
 *
 * @package PlinthStack\PluginKit
 */

namespace PlinthStack\PluginKit;

use Composer\InstalledVersions;
use RuntimeException;
use stdClass;

/**
 * Reads `extra.plugin-kit` from the composer.json of every installed package, the kit included.
 */
class Extensions {

	/**
	 * Returns each target file's template.
	 *
	 * @return array<string, string> Absolute template paths by target path, relative to the plugin.
	 * @throws RuntimeException When a declaration is invalid, or two packages write the same file.
	 */
	public static function templates(): array {
		$templates = array();
		$owners    = array();
		foreach ( self::declarations() as $package => $declaration ) {
			foreach ( self::files( $package, $declaration, 'templates' ) as $target => $source ) {
				self::inside( $package, $target );
				// File names that differ only in case are one file on macOS and Windows.
				$key = strtolower( $target );
				if ( isset( $owners[ $key ] ) ) {
					throw new RuntimeException( "{$target}: written by both {$owners[ $key ]} and {$package}" );
				}
				$owners[ $key ]       = $package;
				$templates[ $target ] = $source;
			}
		}
		ksort( $templates );
		return $templates;
	}

	/**
	 * Returns the line templates of each file whose lines sync keeps current.
	 *
	 * @param array<mixed>          $values    The plugin-kit.json values, which a target path can use.
	 * @param array<string, string> $templates The files that have a template.
	 * @return array Each template's package and path, by target path.
	 * @throws RuntimeException When a declaration is invalid, or a file also has a template or another spelling.
	 *
	 * @phpstan-return array<string, list<array{package: string, path: string}>>
	 */
	public static function lines( array $values, array $templates ): array {
		$lines     = array();
		$spellings = array();
		$written   = array_change_key_case( $templates );
		foreach ( self::declarations() as $package => $declaration ) {
			foreach ( self::files( $package, $declaration, 'lines' ) as $target => $path ) {
				$target = Placeholders::fill( $package, $target, $values )['text'];
				self::inside( $package, $target );
				$key = strtolower( $target );
				if ( isset( $written[ $key ] ) ) {
					throw new RuntimeException( "{$target}: has both a template and lines from {$package}" );
				}
				// File names that differ only in case are one file on macOS and Windows.
				if ( ( $spellings[ $key ] ?? $target ) !== $target ) {
					throw new RuntimeException( "{$target}: {$package} spells it differently from another package's {$spellings[ $key ]}" );
				}
				$spellings[ $key ]  = $target;
				$lines[ $target ][] = array(
					'package' => $package,
					'path'    => $path,
				);
			}
		}
		ksort( $lines );
		return $lines;
	}

	/**
	 * Returns the files one package declares.
	 *
	 * @param string $package     Package name.
	 * @param array  $declaration The package's declaration.
	 * @param string $kind        `templates` or `lines`.
	 * @return array<string, string> Absolute template paths by target path.
	 * @throws RuntimeException When the declaration is not an object, or a template is missing.
	 *
	 * @phpstan-param array{path: string, extra: stdClass} $declaration
	 */
	private static function files( string $package, array $declaration, string $kind ): array {
		$declared = $declaration['extra']->{ $kind } ?? new stdClass();
		if ( ! $declared instanceof stdClass ) {
			throw new RuntimeException( "{$package}: extra.plugin-kit.{$kind} must be an object" );
		}
		$files = array();
		foreach ( get_object_vars( $declared ) as $target => $source ) {
			$files[ (string) $target ] = self::file( $package, $declaration['path'], $source );
		}
		return $files;
	}

	/**
	 * Stops when a target is outside the plugin.
	 *
	 * @param string $package Package name.
	 * @param string $target  The target path.
	 * @throws RuntimeException When it is.
	 */
	private static function inside( string $package, string $target ): void {
		if ( ! preg_match( '#^[^/\\\\:]+(/[^/\\\\:]+)*$#', $target ) || array_intersect( array( '.', '..' ), explode( '/', $target ) ) ) {
			throw new RuntimeException( "{$package}: template target \"{$target}\" must be a path inside the plugin" );
		}
	}

	/**
	 * Returns the kit's schema with the keys other packages add.
	 *
	 * @return stdClass
	 * @throws RuntimeException When a declaration is invalid, or two packages declare the same key.
	 */
	public static function schema(): stdClass {
		$schema = self::json( dirname( __DIR__ ) . '/schema/plugin-kit.schema.json' );
		$keys   = $schema->properties ?? null;
		if ( ! $keys instanceof stdClass || ! is_array( $schema->required ?? null ) ) {
			throw new RuntimeException( 'The kit\'s schema needs properties and required' );
		}
		$owners = array_fill_keys( array_keys( get_object_vars( $keys ) ), 'plinthstack/plugin-kit' );

		foreach ( self::declarations() as $package => $declaration ) {
			if ( ! isset( $declaration['extra']->schema ) ) {
				continue;
			}
			$added = self::added( $package, self::file( $package, $declaration['path'], $declaration['extra']->schema ) );
			foreach ( $added['properties'] as $key => $rule ) {
				if ( isset( $owners[ $key ] ) ) {
					throw new RuntimeException( "{$key}: declared by both {$owners[ $key ]} and {$package}" );
				}
				$owners[ $key ] = $package;
				$keys->{$key}   = $rule;
			}
			$schema->required = array_merge( $schema->required, $added['required'] );
		}
		return $schema;
	}

	/**
	 * Reads the keys a package adds.
	 *
	 * @param string $package Package name.
	 * @param string $path    Path to its schema.
	 * @return array{properties: array<mixed>, required: array<mixed>}
	 * @throws RuntimeException When the schema has no keys, or `required` is not a list.
	 */
	private static function added( string $package, string $path ): array {
		$schema   = self::json( $path );
		$required = $schema->required ?? array();
		if ( ! ( $schema->properties ?? null ) instanceof stdClass || ! is_array( $required ) ) {
			throw new RuntimeException( "{$package}: its schema needs a properties object, and required must be a list" );
		}
		return array(
			'properties' => get_object_vars( $schema->properties ),
			'required'   => $required,
		);
	}

	/**
	 * Returns the packages that declare `extra.plugin-kit`, sorted by name.
	 *
	 * @return array<string, array{path: string, extra: stdClass}>
	 * @throws RuntimeException When `extra.plugin-kit` is not an object.
	 */
	private static function declarations(): array {
		$declarations = array();
		foreach ( array_unique( InstalledVersions::getInstalledPackages() ) as $package ) {
			$path = InstalledVersions::getInstallPath( $package );
			if ( null === $path || ! is_file( "{$path}/composer.json" ) ) {
				continue;
			}
			$extra = self::json( "{$path}/composer.json" )->extra ?? null;
			if ( ! $extra instanceof stdClass || ! isset( $extra->{'plugin-kit'} ) ) {
				continue;
			}
			if ( ! $extra->{'plugin-kit'} instanceof stdClass ) {
				throw new RuntimeException( "{$package}: extra.plugin-kit must be an object" );
			}
			$declarations[ $package ] = array(
				'path'  => $path,
				'extra' => $extra->{'plugin-kit'},
			);
		}
		ksort( $declarations );
		return $declarations;
	}

	/**
	 * Returns the absolute path of a file a package declares.
	 *
	 * @param string $package Package name.
	 * @param string $path    The package's folder.
	 * @param mixed  $file    The declared path.
	 * @return string
	 * @throws RuntimeException When there is no such file.
	 */
	private static function file( string $package, string $path, mixed $file ): string {
		if ( ! is_string( $file ) || ! is_file( "{$path}/{$file}" ) ) {
			throw new RuntimeException( "{$package}: extra.plugin-kit names a missing file" . ( is_string( $file ) ? ", {$file}" : '' ) );
		}
		return "{$path}/{$file}";
	}

	/**
	 * Reads a JSON object.
	 *
	 * @param string $path Path to the file.
	 * @return stdClass
	 * @throws RuntimeException When the file holds anything else.
	 */
	public static function json( string $path ): stdClass {
		$data = json_decode( (string) file_get_contents( $path ) );
		if ( ! $data instanceof stdClass ) {
			throw new RuntimeException( "{$path}: not a JSON object" );
		}
		return $data;
	}
}
