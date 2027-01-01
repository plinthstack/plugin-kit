<?php
/**
 * Placeholders in templates.
 *
 * @package PlinthStack\PluginKit
 */

namespace PlinthStack\PluginKit;

use RuntimeException;

/**
 * Replaces `{{ key }}` with values from plugin-kit.json.
 */
class Placeholders {

	/**
	 * Fills the placeholders in a text.
	 *
	 * @param string       $target The generated file, for messages.
	 * @param string       $text   The text.
	 * @param array<mixed> $values The plugin-kit.json values.
	 * @return array{text: string, keys: list<string>} The filled text, and the keys it used.
	 * @throws RuntimeException When a key has no text value.
	 */
	public static function fill( string $target, string $text, array $values ): array {
		$keys   = array();
		$filled = preg_replace_callback(
			// The first half matches GitHub's ${{ }} expressions, whose strings can hold braces, to leave them alone.
			'/\$\{\{(?:\'[^\']*\'|[^\'])*?\}\}|\{\{(.*?)\}\}/',
			function ( array $found ) use ( $target, $values, &$keys ): string {
				if ( ! isset( $found[1] ) ) {
					return $found[0];
				}
				$key   = trim( $found[1] );
				$value = $values[ $key ] ?? null;
				if ( ! is_string( $value ) || preg_match( '/[\r\n]/', $value ) ) {
					throw new RuntimeException( "{$target}: needs \"{$key}\" in plugin-kit.json, as one line of text" );
				}
				$keys[] = $key;
				return trim( $value );
			},
			$text
		);
		return array(
			'text' => (string) $filled,
			'keys' => $keys,
		);
	}
}
