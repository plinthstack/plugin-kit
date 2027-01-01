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
 * Sets each key whose template name or value has a placeholder, at any depth, and leaves every other key to the plugin.
 */
class JsonTemplate implements GeneratedFile {

	/**
	 * The filled template, which a new file starts with.
	 *
	 * @var stdClass
	 */
	private stdClass $content;

	/**
	 * The keys that sync sets: where each one is, its value, and the plugin-kit.json keys it comes from.
	 *
	 * @var list<array{path: list<string>, value: mixed, keys: list<string>}>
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
		$template      = Extensions::json( $source );
		$keys          = array();
		$this->content = new stdClass();
		foreach ( get_object_vars( $template ) as $name => $value ) {
			$this->content->{ $this->text( (string) $name, $values, $keys ) } = $this->fill( $value, $values, $keys );
		}
		$this->own( $template, $values, array() );
	}

	/**
	 * Collects the keys that sync sets in an object of the template.
	 *
	 * @param stdClass     $template The object.
	 * @param array<mixed> $values   The plugin-kit.json values.
	 * @param array        $path     Where it is.
	 *
	 * @phpstan-param list<string> $path
	 */
	private function own( stdClass $template, array $values, array $path ): void {
		foreach ( get_object_vars( $template ) as $name => $value ) {
			$keys = array();
			$here = array_merge( $path, array( $this->text( (string) $name, $values, $keys ) ) );
			if ( ! $keys && $value instanceof stdClass ) {
				$this->own( $value, $values, $here );
				continue;
			}
			$filled = $this->fill( $value, $values, $keys );
			if ( $keys ) {
				$this->owned[] = array(
					'path'  => $here,
					'value' => $filled,
					'keys'  => array_values( array_unique( $keys ) ),
				);
			}
		}
	}

	/**
	 * Returns the file's new content.
	 *
	 * @param string|null $current The file's content now; null when there is no file.
	 * @return string
	 * @throws RuntimeException When the file is not a JSON object, or has another type where sync needs an object.
	 */
	public function render( ?string $current ): string {
		if ( null === $current ) {
			return self::encode( $this->content, "\t" );
		}
		$data  = $this->decode( $current );
		$stale = $this->stale( $data );
		foreach ( $stale as $owned ) {
			$this->set( $data, $owned['path'], $owned['value'] );
		}
		// An up-to-date file keeps the plugin's own formatting.
		return $stale ? self::encode( $data, preg_match( '/^([ \t]+)\S/m', $current, $indent ) ? $indent[1] : "\t" ) : $current;
	}

	/**
	 * Compares a file with what sync would write.
	 *
	 * @param string $current The file's content now.
	 * @return string[] One message per key that differs.
	 * @throws RuntimeException When the file is not a JSON object.
	 */
	public function problems( string $current ): array {
		$this->render( $current );
		return array_map(
			fn( $owned ) => "{$this->target}: " . implode( ', ', $owned['keys'] ) . ' in plugin-kit.json gives "' . implode( '.', $owned['path'] ) . '": ' . json_encode( $owned['value'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . ', which is not in the file; run plugin-kit sync',
			$this->stale( $this->decode( $current ) )
		);
	}

	/**
	 * Returns the keys sync sets that a file lacks or has with another value.
	 *
	 * @param stdClass $data The file's data.
	 * @return list<array{path: list<string>, value: mixed, keys: list<string>}>
	 */
	private function stale( stdClass $data ): array {
		return array_values(
			array_filter(
				$this->owned,
				function ( $owned ) use ( $data ) {
					$value = $data;
					foreach ( $owned['path'] as $name ) {
						if ( ! $value instanceof stdClass || ! property_exists( $value, $name ) ) {
							return true;
						}
						$value = $value->{ $name };
					}
					return json_encode( $value ) !== json_encode( $owned['value'] );
				}
			)
		);
	}

	/**
	 * Sets a value, adding the objects that lead to it.
	 *
	 * @param stdClass $data  The file's data.
	 * @param array    $path  Where the value goes.
	 * @param mixed    $value The value.
	 * @throws RuntimeException When something other than an object is on the way.
	 *
	 * @phpstan-param list<string> $path
	 */
	private function set( stdClass $data, array $path, mixed $value ): void {
		$last = array_pop( $path );
		foreach ( $path as $name ) {
			// PHP tools write an empty object as [].
			$next = $data->{ $name } ?? array();
			if ( array() === $next ) {
				$next            = new stdClass();
				$data->{ $name } = $next;
			}
			if ( ! $next instanceof stdClass ) {
				throw new RuntimeException( "{$this->target}: \"{$name}\" must be an object" );
			}
			$data = $next;
		}
		$data->{ (string) $last } = $value;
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
	 * Formats data, with a newline at the end.
	 *
	 * @param stdClass $data   The data.
	 * @param string   $indent One level of indentation.
	 * @return string
	 */
	private static function encode( stdClass $data, string $indent ): string {
		$json = (string) json_encode( $data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION );
		return preg_replace_callback( '/^(?: {4})+/m', fn( $found ) => str_repeat( $indent, intdiv( strlen( $found[0] ), 4 ) ), $json ) . "\n";
	}
}
