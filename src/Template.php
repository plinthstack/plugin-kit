<?php
/**
 * One generated file.
 *
 * @package PlinthStack\PluginKit
 */

namespace PlinthStack\PluginKit;

use RuntimeException;

/**
 * Fills a template from plugin-kit.json and keeps the local sections of the file it replaces.
 *
 * A local section is the lines between `plugin-kit:local <name>` and `plugin-kit:end <name>`, in the file's own comment style.
 */
class Template {

	/**
	 * The template's lines, each with the plugin-kit.json keys it uses. Local sections hold only their default lines.
	 *
	 * @var list<array{text: string, keys: list<string>, section: string}>
	 */
	private array $lines = array();

	/**
	 * Reads and fills a template.
	 *
	 * @param string       $target The generated file's path, relative to the plugin.
	 * @param string       $source The template's path.
	 * @param array<mixed> $values The plugin-kit.json values.
	 * @throws RuntimeException When the template uses a key that has no text value.
	 */
	public function __construct( private string $target, string $source, array $values ) {
		foreach ( self::parse( $source, (string) file_get_contents( $source ) ) as $line ) {
			$keys = array();
			// The first half matches GitHub's ${{ }} expressions, whose strings can hold braces, to leave them alone.
			$text = preg_replace_callback(
				'/\$\{\{(?:\'[^\']*\'|[^\'])*?\}\}|\{\{(.*?)\}\}/',
				function ( array $found ) use ( $values, &$keys ): string {
					if ( ! isset( $found[1] ) ) {
						return $found[0];
					}
					$key   = trim( $found[1] );
					$value = $values[ $key ] ?? null;
					if ( ! is_string( $value ) || preg_match( '/[\r\n]/', $value ) ) {
						throw new RuntimeException( "{$this->target}: needs \"{$key}\" in plugin-kit.json, as one line of text" );
					}
					$keys[] = $key;
					return str_ends_with( $this->target, '.json' )
						? substr( (string) json_encode( $value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ), 1, -1 )
						: $value;
				},
				$line['text']
			);

			$this->lines[] = array(
				'text'    => (string) $text,
				'keys'    => $keys,
				'section' => $line['section'],
			);
		}
	}

	/**
	 * Returns the file's new content.
	 *
	 * @param string|null $current The file's content now; null when there is no file.
	 * @return string
	 * @throws RuntimeException When writing it would lose text the plugin owns.
	 */
	public function render( ?string $current ): string {
		$kept     = null === $current ? array() : self::sections( self::parse( $this->target, $current ) );
		$sections = self::sections( $this->lines );
		if ( null !== $current && $sections && ! $kept ) {
			throw new RuntimeException( "{$this->target}: not written by plugin-kit, so sync leaves it alone. Delete it, run sync, then add this plugin's own lines to the local section \"" . array_key_first( $sections ) . '"' );
		}
		foreach ( array_diff_key( $kept, $sections ) as $name => $lines ) {
			if ( $lines ) {
				throw new RuntimeException( "{$this->target}: the template has no local section \"{$name}\"; move its lines or delete them" );
			}
		}

		$output = array();
		foreach ( $this->lines as $line ) {
			if ( '' !== $line['section'] && isset( $kept[ $line['section'] ] ) ) {
				continue;
			}
			$output[] = $line['text'];
			$opened   = self::marker( $line['text'], 'local' );
			if ( null !== $opened ) {
				array_push( $output, ...( $kept[ $opened ] ?? array() ) );
			}
		}
		return implode( "\n", $output );
	}

	/**
	 * Compares a file with what sync would write.
	 *
	 * @param string $current The file's content now.
	 * @return string[] One message per problem; empty when sync would change nothing.
	 */
	public function problems( string $current ): array {
		if ( $this->render( $current ) === $current ) {
			return array();
		}

		$actual   = array_values( array_filter( self::parse( $this->target, $current ), fn( $line ) => '' === $line['section'] ) );
		$expected = array_values( array_filter( $this->lines, fn( $line ) => '' === $line['section'] ) );
		$texts    = array_column( $actual, 'text' );
		$problems = array();
		foreach ( $expected as $line ) {
			if ( $line['keys'] && ! in_array( $line['text'], $texts, true ) ) {
				$problems[] = "{$this->target}: " . implode( ', ', $line['keys'] ) . " in plugin-kit.json gives \"{$line['text']}\", which is not in the file; run plugin-kit sync";
			}
		}

		foreach ( $actual as $index => $line ) {
			$wanted = $expected[ $index ] ?? null;
			if ( null !== $wanted && ( $wanted['text'] === $line['text'] || $wanted['keys'] ) ) {
				continue;
			}
			$problems[] = "{$this->target}:{$line['number']}: edited by hand" . $this->advice();
			return $problems;
		}
		return $problems ? $problems : array( "{$this->target}: lines are missing" . $this->advice() );
	}

	/**
	 * Says how to resolve a hand edit.
	 *
	 * @return string
	 */
	private function advice(): string {
		$names = array_keys( self::sections( $this->lines ) );
		return $names
			? '; keep a change in the local section "' . implode( '" or "', $names ) . '", then run plugin-kit sync'
			: '; change plugin-kit.json instead, then run plugin-kit sync';
	}

	/**
	 * Splits content into lines and names the local section each one is in. Marker lines are outside it.
	 *
	 * @param string $file    The file's name, for messages.
	 * @param string $content The content.
	 * @return list<array{text: string, number: int, section: string}>
	 * @throws RuntimeException When the markers don't pair up.
	 */
	private static function parse( string $file, string $content ): array {
		$lines = array();
		$open  = '';
		$seen  = array();
		foreach ( explode( "\n", $content ) as $index => $text ) {
			$number = $index + 1;
			$starts = self::marker( $text, 'local' );
			$ends   = self::marker( $text, 'end' );
			if ( null === $starts && null === $ends && preg_match( '/\bplugin-kit:(local|end)\b/', $text ) ) {
				throw new RuntimeException( "{$file}:{$number}: a local section marker needs a name" );
			}
			if ( ( null !== $starts && ( '' !== $open || isset( $seen[ $starts ] ) ) ) || ( null !== $ends && $ends !== $open ) ) {
				throw new RuntimeException( "{$file}:{$number}: unexpected marker for the local section \"" . ( $starts ?? $ends ) . '"' );
			}
			if ( null !== $ends ) {
				$open = '';
			}
			$lines[] = array(
				'text'    => $text,
				'number'  => $number,
				'section' => $open,
			);
			if ( null !== $starts ) {
				$open            = $starts;
				$seen[ $starts ] = true;
			}
		}
		if ( '' !== $open ) {
			throw new RuntimeException( "{$file}: the local section \"{$open}\" has no end marker" );
		}
		return $lines;
	}

	/**
	 * Returns the lines of each local section, by name.
	 *
	 * @param list<array{text: string, section: string}> $lines Parsed lines.
	 * @return array<string, list<string>>
	 */
	private static function sections( array $lines ): array {
		$sections = array();
		foreach ( $lines as $line ) {
			$opened = self::marker( $line['text'], 'local' );
			if ( null !== $opened ) {
				$sections[ $opened ] = array();
			} elseif ( '' !== $line['section'] ) {
				$sections[ $line['section'] ][] = $line['text'];
			}
		}
		return $sections;
	}

	/**
	 * Returns the section a marker line names, or null for any other line.
	 *
	 * @param string $text The line.
	 * @param string $kind `local` or `end`.
	 * @return string|null
	 */
	private static function marker( string $text, string $kind ): ?string {
		return preg_match( "/\bplugin-kit:{$kind} ([\w-]+)/", $text, $found ) ? $found[1] : null;
	}
}
