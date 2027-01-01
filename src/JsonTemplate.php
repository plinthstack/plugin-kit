<?php
/**
 * One generated JSON file.
 *
 * @package PlinthStack\PluginKit
 */

namespace PlinthStack\PluginKit;

use RuntimeException;
use stdClass;

/**
 * Sets the top-level keys whose template name or value has a placeholder, and leaves every other key to the plugin.
 */
class JsonTemplate implements GeneratedFile {

	/**
	 * The filled template, which a new file starts with.
	 *
	 * @var stdClass
	 */
	private stdClass $content;

	/**
	 * The plugin-kit.json keys behind each top-level key that sync sets.
	 *
	 * @var array<list<string>>
	 */
	private array $owned = array();

	/**
	 * Reads and fills a template.
	 *
	 * @param string       $target The generated file's path, relative to the plugin.
	 * @param string       $source The template's path.
	 * @param array<mixed> $values The plugin-kit.json values.
	 * @throws RuntimeException When the template is not a JSON object, or uses a key that has no text value.
	 */
	public function __construct( private string $target, string $source, array $values ) {
		$this->content = new stdClass();
		foreach ( get_object_vars( Extensions::json( $source ) ) as $name => $value ) {
			$keys                     = array();
			$name                     = $this->text( (string) $name, $values, $keys );
			$this->content->{ $name } = $this->fill( $value, $values, $keys );
			if ( $keys ) {
				$this->owned[ $name ] = array_values( array_unique( $keys ) );
			}
		}
	}

	/**
	 * Returns the file's new content.
	 *
	 * @param string|null $current The file's content now; null when there is no file.
	 * @return string
	 * @throws RuntimeException When the file is not a JSON object.
	 */
	public function render( ?string $current ): string {
		if ( null === $current ) {
			return self::encode( $this->content );
		}
		$data  = $this->decode( $current );
		$stale = $this->stale( $data );
		foreach ( $stale as $name ) {
			$data->{ $name } = $this->content->{ $name };
		}
		// An up-to-date file keeps the plugin's own formatting.
		return $stale ? self::encode( $data ) : $current;
	}

	/**
	 * Compares a file with what sync would write.
	 *
	 * @param string $current The file's content now.
	 * @return string[] One message per key that differs.
	 * @throws RuntimeException When the file is not a JSON object.
	 */
	public function problems( string $current ): array {
		return array_map(
			fn( $name ) => "{$this->target}: " . implode( ', ', $this->owned[ $name ] ) . " in plugin-kit.json gives \"{$name}\": " . json_encode( $this->content->{ $name }, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . ', which is not in the file; run plugin-kit sync',
			$this->stale( $this->decode( $current ) )
		);
	}

	/**
	 * Returns the keys sync sets that a file lacks or has with another value.
	 *
	 * @param stdClass $data The file's data.
	 * @return list<int|string>
	 */
	private function stale( stdClass $data ): array {
		return array_values(
			array_filter(
				array_keys( $this->owned ),
				fn( $name ) => ! property_exists( $data, (string) $name ) || json_encode( $data->{ $name } ) !== json_encode( $this->content->{ $name } )
			)
		);
	}

	/**
	 * Fills the placeholders in a value, at any depth.
	 *
	 * @param mixed        $value  The value.
	 * @param array<mixed> $values The plugin-kit.json values.
	 * @param array        $keys   Gains each key used.
	 * @return mixed
	 *
	 * @phpstan-param list<string> $keys
	 */
	private function fill( mixed $value, array $values, array &$keys ): mixed {
		if ( is_string( $value ) ) {
			return $this->text( $value, $values, $keys );
		}
		if ( is_array( $value ) ) {
			foreach ( $value as $index => $item ) {
				$value[ $index ] = $this->fill( $item, $values, $keys );
			}
		}
		if ( $value instanceof stdClass ) {
			$filled = new stdClass();
			foreach ( get_object_vars( $value ) as $name => $item ) {
				$name              = $this->text( (string) $name, $values, $keys );
				$filled->{ $name } = $this->fill( $item, $values, $keys );
			}
			return $filled;
		}
		return $value;
	}

	/**
	 * Fills the placeholders in a string or a key's name.
	 *
	 * @param string       $text   The text.
	 * @param array<mixed> $values The plugin-kit.json values.
	 * @param array        $keys   Gains each key used.
	 * @return string
	 *
	 * @phpstan-param list<string> $keys
	 */
	private function text( string $text, array $values, array &$keys ): string {
		$filled = Placeholders::fill( $this->target, $text, $values );
		array_push( $keys, ...$filled['keys'] );
		return $filled['text'];
	}

	/**
	 * Reads the file's data.
	 *
	 * @param string $content The file's content.
	 * @return stdClass
	 * @throws RuntimeException When it is not a JSON object.
	 */
	private function decode( string $content ): stdClass {
		$data = json_decode( $content );
		if ( ! $data instanceof stdClass ) {
			throw new RuntimeException( "{$this->target}: not a JSON object, so sync leaves it alone. Fix it or delete it" );
		}
		return $data;
	}

	/**
	 * Formats data as the kit's `.editorconfig` asks: tabs, and a newline at the end.
	 *
	 * @param stdClass $data The data.
	 * @return string
	 */
	private static function encode( stdClass $data ): string {
		$json = (string) json_encode( $data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION );
		return preg_replace_callback( '/^(?: {4})+/m', fn( $found ) => str_repeat( "\t", intdiv( strlen( $found[0] ), 4 ) ), $json ) . "\n";
	}
}
