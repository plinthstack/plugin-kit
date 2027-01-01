<?php
/**
 * Writes a plugin's generated files.
 *
 * @package PlinthStack\PluginKit
 */

namespace PlinthStack\PluginKit;

use RuntimeException;

/**
 * Generates files from templates and plugin-kit.json, or checks that they are current.
 */
class Sync {

	/**
	 * Returns what keeps the generated files in a folder from being current.
	 *
	 * @param string $dir The plugin's folder.
	 * @return string[] One message per problem; empty when every file is current.
	 */
	public static function check( string $dir ): array {
		return self::each(
			$dir,
			function ( GeneratedFile $template, string $target, ?string $current ): array {
				if ( null !== $current ) {
					return $template->problems( $current );
				}
				$template->render( null );
				return array( "{$target}: missing; run plugin-kit sync" );
			}
		);
	}

	/**
	 * Writes every generated file, or none when one of them has a problem.
	 *
	 * @param string $dir The plugin's folder.
	 * @return array{problems: string[], written: string[]} Problems, and the files that changed.
	 */
	public static function write( string $dir ): array {
		$files    = array();
		$problems = self::each(
			$dir,
			function ( GeneratedFile $template, string $target, ?string $current ) use ( &$files ): array {
				$content = $template->render( $current );
				if ( $content !== $current ) {
					$files[ $target ] = $content;
				}
				return array();
			}
		);

		$written = array();
		foreach ( $problems ? array() : $files as $target => $content ) {
			$folder = dirname( "{$dir}/{$target}" );
			if ( ( ! is_dir( $folder ) && ! mkdir( $folder, 0777, true ) ) || false === file_put_contents( "{$dir}/{$target}", $content ) ) {
				$problems[] = "{$target}: could not be written";
				continue;
			}
			$written[] = $target;
		}
		return array(
			'problems' => $problems,
			'written'  => $written,
		);
	}

	/**
	 * Runs a callback on each template and collects the problems.
	 *
	 * @param string   $dir      The plugin's folder.
	 * @param callable $callback Takes the template, its target and the target's content, and returns problems.
	 * @return string[]
	 *
	 * @phpstan-param callable(GeneratedFile, string, ?string): string[] $callback
	 */
	private static function each( string $dir, callable $callback ): array {
		$problems = Validate::errors( "{$dir}/plugin-kit.json" );
		if ( $problems ) {
			return $problems;
		}
		try {
			$values    = get_object_vars( Extensions::json( "{$dir}/plugin-kit.json" ) );
			$templates = Extensions::templates();
			$lines     = Extensions::lines( $values, $templates );
		} catch ( RuntimeException $exception ) {
			return array( $exception->getMessage() );
		}

		foreach ( array_keys( $templates + $lines ) as $target ) {
			try {
				$current = is_file( "{$dir}/{$target}" ) ? (string) file_get_contents( "{$dir}/{$target}" ) : null;
				array_push( $problems, ...$callback( self::file( $target, $templates[ $target ] ?? null, $lines[ $target ] ?? array(), $values ), $target, $current ) );
			} catch ( RuntimeException $exception ) {
				$problems[] = $exception->getMessage();
			}
		}
		return $problems;
	}

	/**
	 * Returns the object that renders a file.
	 *
	 * @param string       $target The file's path, relative to the plugin.
	 * @param string|null  $source Its template's path, when it has one.
	 * @param array        $lines  Otherwise, the package and path of each template of lines in it.
	 * @param array<mixed> $values The plugin-kit.json values.
	 * @return GeneratedFile
	 *
	 * @phpstan-param list<array{package: string, path: string}> $lines
	 */
	private static function file( string $target, ?string $source, array $lines, array $values ): GeneratedFile {
		if ( null === $source ) {
			return new Lines( $target, $lines, $values );
		}
		return str_ends_with( $target, '.json' ) ? new JsonTemplate( $target, $source, $values ) : new Template( $target, $source, $values );
	}
}
