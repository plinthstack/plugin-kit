<?php
/**
 * Reads a plugin's version.
 *
 * @package PlinthStack\PluginKit
 */

namespace PlinthStack\PluginKit;

use RuntimeException;

/**
 * Checks that every place that holds the version agrees.
 */
class Version {

	/**
	 * Returns the version in the main file's header, its `<PREFIX>_VERSION` constant and readme.txt's `Stable tag`.
	 *
	 * @param string      $dir The plugin's folder.
	 * @param string|null $tag A git tag that must name it, with or without a leading `v`.
	 * @return string
	 * @throws RuntimeException When they differ, or one is missing.
	 */
	public static function read( string $dir, ?string $tag = null ): string {
		$problems = Validate::errors( "{$dir}/plugin-kit.json" );
		if ( $problems ) {
			throw new RuntimeException( implode( "\n", $problems ) );
		}
		$values   = get_object_vars( Extensions::json( "{$dir}/plugin-kit.json" ) );
		$main     = Placeholders::fill( 'plugin-kit.json', '{{ slug }}.php', $values )['text'];
		$constant = strtoupper( Placeholders::fill( 'plugin-kit.json', '{{ prefix }}_VERSION', $values )['text'] );

		$found = array(
			"{$main} header"        => self::first( '/^[ \t\/*#@]*Version:[ \t]*(.*?)[ \t]*\r?$/mi', "{$dir}/{$main}", $main ),
			$constant               => self::first( "/^[ \\t]*define\\(\\s*'{$constant}',\\s*'([^']*)'\\s*\\);/m", "{$dir}/{$main}", $main ),
			'readme.txt Stable tag' => self::first( '/^Stable tag:[ \t]*(.*?)[ \t]*\r?$/mi', "{$dir}/readme.txt", 'readme.txt' ),
		);
		// A missing line reads as empty, and three empty strings agree.
		$version = reset( $found );
		if ( '' === $version || 1 !== count( array_unique( $found ) ) ) {
			throw new RuntimeException( 'Version mismatch: ' . implode( ', ', array_map( fn( $place, $value ) => "{$place} '{$value}'", array_keys( $found ), $found ) ) );
		}
		if ( null !== $tag && preg_replace( '/^v/', '', $tag ) !== $version ) {
			throw new RuntimeException( "The tag {$tag} doesn't name version {$version}" );
		}
		return $version;
	}

	/**
	 * Returns a pattern's first match in a file.
	 *
	 * @param string $pattern The pattern, with the value as its first group.
	 * @param string $path    The file's path.
	 * @param string $name    The file's name, for messages.
	 * @return string The value, or an empty string.
	 * @throws RuntimeException When there is no such file.
	 */
	private static function first( string $pattern, string $path, string $name ): string {
		if ( ! is_file( $path ) ) {
			throw new RuntimeException( "{$name} not found" );
		}
		return preg_match( $pattern, (string) file_get_contents( $path ), $found ) ? $found[1] : '';
	}
}
