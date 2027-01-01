<?php
/**
 * The plugin-kit command line.
 *
 * @package PlinthStack\PluginKit
 */

namespace PlinthStack\PluginKit;

use RuntimeException;

/**
 * Dispatches plugin-kit commands.
 */
class Cli {

	/**
	 * Runs the command named in the arguments.
	 *
	 * @param string[] $argv Command-line arguments, script name first.
	 * @return int Exit code: 0 valid, 1 invalid, 2 usage error.
	 */
	public static function run( array $argv ): int {
		$rest     = array_slice( $argv, 2 );
		$commands = array(
			'validate' => fn() => self::report( Validate::errors( $rest[0] ?? 'plugin-kit.json' ), array( ( $rest[0] ?? 'plugin-kit.json' ) . ' is valid' ) ),
			'sync'     => fn() => $rest ? self::report( Sync::check( '.' ), array( 'Generated files are current' ) ) : self::sync(),
			'version'  => fn() => self::report( array(), array( Version::read( '.', $rest[0] ?? null ) ) ),
			'check'    => fn() => Check::run( ! $rest ),
			'zip'      => fn() => self::report( array(), Zip::build( '.' ) ),
		);
		$name     = $argv[1] ?? '';
		$flags    = array(
			'sync'  => '--check',
			'check' => '--no-js',
		);
		$max      = 'zip' === $name ? 0 : 1;
		if ( ! isset( $commands[ $name ] ) || count( $rest ) > $max || ( $rest && isset( $flags[ $name ] ) && array( $flags[ $name ] ) !== $rest ) ) {
			fwrite( STDERR, "Usage: plugin-kit validate [path]\n       plugin-kit sync [--check]\n       plugin-kit version [tag]\n       plugin-kit check [--no-js]\n       plugin-kit zip\n" );
			return 2;
		}
		try {
			return $commands[ $name ]();
		} catch ( RuntimeException $exception ) {
			return self::report( array( $exception->getMessage() ), array() );
		}
	}

	/**
	 * Writes the generated files.
	 *
	 * @return int Exit code.
	 */
	private static function sync(): int {
		$result = Sync::write( '.' );
		$done   = array_map( fn( $file ) => "Wrote {$file}", $result['written'] );
		return self::report( $result['problems'], $done ? $done : array( 'Generated files are current' ) );
	}

	/**
	 * Prints the problems, or the success messages when there are none.
	 *
	 * @param string[] $problems Problems.
	 * @param string[] $done     Success messages.
	 * @return int Exit code.
	 */
	private static function report( array $problems, array $done ): int {
		fwrite( $problems ? STDERR : STDOUT, implode( "\n", $problems ? $problems : $done ) . "\n" );
		return $problems ? 1 : 0;
	}
}
