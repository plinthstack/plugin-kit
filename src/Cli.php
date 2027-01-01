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
		$command = $argv[1] ?? '';
		$rest    = array_slice( $argv, 2 );
		if ( 'validate' === $command && count( $rest ) <= 1 ) {
			$path = $rest[0] ?? 'plugin-kit.json';
			return self::report( Validate::errors( $path ), array( "{$path} is valid" ) );
		}
		if ( 'sync' === $command && array( '--check' ) === $rest ) {
			return self::report( Sync::check( '.' ), array( 'Generated files are current' ) );
		}
		if ( 'sync' === $command && ! $rest ) {
			$result = Sync::write( '.' );
			$done   = array_map( fn( $file ) => "Wrote {$file}", $result['written'] );
			return self::report( $result['problems'], $done ? $done : array( 'Generated files are current' ) );
		}

		if ( 'zip' === $command && ! $rest ) {
			try {
				return self::report( array(), Zip::build( '.' ) );
			} catch ( RuntimeException $exception ) {
				return self::report( array( $exception->getMessage() ), array() );
			}
		}

		fwrite( STDERR, "Usage: plugin-kit validate [path]\n       plugin-kit sync [--check]\n       plugin-kit zip\n" );
		return 2;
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
