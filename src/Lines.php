<?php
/**
 * Single lines that sync keeps current in a file the plugin owns.
 *
 * @package PlinthStack\PluginKit
 */

namespace PlinthStack\PluginKit;

use RuntimeException;

/**
 * Sets the value in each line a template lists, and leaves the rest of the file, and the line's spacing, alone.
 *
 * Lines are found as their readers find them: WordPress uses the first header with a name, in any case and behind any
 * comment characters, and PHPCS uses the last `<config>` with a name.
 */
class Lines implements GeneratedFile {

	/**
	 * The lines to keep current. Each pattern matches the text before the value, the value, and the text after it.
	 *
	 * @var array<string, array{pattern: string, text: string, value: string, keys: list<string>, package: string}>
	 */
	private array $lines = array();

	/**
	 * Whether the file is XML, where a line inside a comment doesn't count and every other match does.
	 *
	 * @var bool
	 */
	private bool $xml;

	/**
	 * Reads and fills the templates.
	 *
	 * @param string       $target  The file's path, relative to the plugin.
	 * @param array        $sources Each template's package and path.
	 * @param array<mixed> $values  The plugin-kit.json values.
	 * @throws RuntimeException When a line doesn't have one placeholder, a key has no text value, or a line is set twice.
	 *
	 * @phpstan-param list<array{package: string, path: string}> $sources
	 */
	public function __construct( private string $target, array $sources, array $values ) {
		$this->xml = (bool) preg_match( '/\.xml(\.dist)?$/', $target );
		foreach ( $sources as $source ) {
			foreach ( explode( "\n", trim( (string) file_get_contents( $source['path'] ), "\n" ) ) as $line ) {
				$this->add( $line, $source['package'], $values );
			}
		}
	}

	/**
	 * Adds one line of a template.
	 *
	 * @param string       $line    The line.
	 * @param string       $package The package it comes from.
	 * @param array<mixed> $values  The plugin-kit.json values.
	 * @throws RuntimeException When the line doesn't have one placeholder, its key has no text value, or it is set twice.
	 */
	private function add( string $line, string $package, array $values ): void {
		if ( ! preg_match( '/^([^{]*)(\{\{.*?\}\})([^{]*)$/', $line, $parts ) ) {
			throw new RuntimeException( "{$this->target}: \"{$line}\" from {$package} needs exactly one placeholder" );
		}
		$filled = Placeholders::fill( $this->target, $parts[2], $values );
		$value  = $filled['text'];
		$text   = $parts[1] . $value . $parts[3];
		$before = ltrim( $parts[1], " \t/*#@" );
		$after  = $parts[3];
		$name   = strtolower( (string) preg_replace( '/\s+/', '', $before ) );
		if ( isset( $this->lines[ $name ] ) ) {
			throw new RuntimeException( "{$this->target}: \"" . trim( $line ) . "\" is set by both {$this->lines[ $name ]['package']} and {$package}" );
		}

		if ( $this->xml ) {
			if ( ! str_contains( $after, '"' ) ) {
				throw new RuntimeException( "{$this->target}: \"" . trim( $line ) . "\" from {$package} must set an attribute" );
			}
			// The value is the whole attribute, such as `8.1-`.
			$value  .= strstr( $after, '"', true );
			$pattern = '/(' . self::pattern( $before, '\s+' ) . ')([^"]*)(")/';
		} elseif ( str_ends_with( $this->target, '.php' ) ) {
			$pattern = '/^((?:[ \t]*<\?php)?[ \t\/*#@]*' . self::pattern( $before, '[ \t]*' ) . ')(.*?)(' . self::pattern( $after, '[ \t]*' ) . '[ \t]*(?:(?:\*\/|\?>).*)?\r?)$/mi';
		} else {
			$pattern = '/^([ \t]*' . self::pattern( ltrim( $parts[1] ), '[ \t]*' ) . ')(.*?)(' . self::pattern( $after, '[ \t]*' ) . '[ \t]*\r?)$/m' . ( str_ends_with( $this->target, '.txt' ) ? 'i' : '' );
		}
		$this->lines[ $name ] = array(
			'pattern' => $pattern,
			'text'    => $text,
			'value'   => $value,
			'keys'    => $filled['keys'],
			'package' => $package,
		);
	}

	/**
	 * Returns the file with each line's value set.
	 *
	 * @param string|null $current The file's content now; null when there is no file.
	 * @return string
	 * @throws RuntimeException When the file or one of the lines is missing.
	 */
	public function render( ?string $current ): string {
		if ( null === $current ) {
			throw new RuntimeException( "{$this->target}: missing; sync keeps lines in it current but doesn't create it" );
		}
		$missing = array();
		foreach ( $this->lines as $line ) {
			$found = $this->find( $line['pattern'], $current );
			if ( ! $found ) {
				$missing[] = "\"{$line['text']}\"";
			}
			// From the end, so that earlier offsets stay right.
			foreach ( array_reverse( $found ) as $match ) {
				$current = substr_replace( $current, $line['value'], $match['offset'], strlen( $match['value'] ) );
			}
		}
		if ( $missing ) {
			throw new RuntimeException( "{$this->target}: add " . implode( ' and ', $missing ) . ', which sync then keeps current' );
		}
		return $current;
	}

	/**
	 * Compares a file with what sync would write.
	 *
	 * @param string $current The file's content now.
	 * @return string[] One message per line with another value.
	 * @throws RuntimeException When one of the lines is missing.
	 */
	public function problems( string $current ): array {
		$this->render( $current );
		$problems = array();
		foreach ( $this->lines as $line ) {
			foreach ( $this->find( $line['pattern'], $current ) as $match ) {
				if ( $match['value'] !== $line['value'] ) {
					$number     = substr_count( $current, "\n", 0, $match['offset'] ) + 1;
					$problems[] = "{$this->target}:{$number}: " . implode( ', ', $line['keys'] ) . " in plugin-kit.json gives \"{$line['value']}\", but the line has \"{$match['value']}\"; run plugin-kit sync";
				}
			}
		}
		return $problems;
	}

	/**
	 * Finds the values a line's pattern matches: the first one, or in XML every one outside a comment.
	 *
	 * @param string $pattern The pattern.
	 * @param string $content The file's content.
	 * @return list<array{value: string, offset: int}>
	 */
	private function find( string $pattern, string $content ): array {
		if ( $this->xml ) {
			$content = (string) preg_replace_callback( '/<!--.*?-->/s', fn( $comment ) => str_repeat( ' ', strlen( $comment[0] ) ), $content );
		}
		preg_match_all( $pattern, $content, $matches, PREG_OFFSET_CAPTURE );
		$found = array();
		foreach ( $matches[2] as list( $value, $offset ) ) {
			$found[] = compact( 'value', 'offset' );
		}
		return $this->xml ? $found : array_slice( $found, 0, 1 );
	}

	/**
	 * Returns a pattern for text whose spacing can differ.
	 *
	 * @param string $text  The text.
	 * @param string $space The pattern for a run of spaces.
	 * @return string
	 */
	private static function pattern( string $text, string $space ): string {
		$words = preg_split( '/[ \t]+/', $text );
		return implode( $space, array_map( fn( $word ) => preg_quote( $word, '/' ), $words ? $words : array() ) );
	}
}
