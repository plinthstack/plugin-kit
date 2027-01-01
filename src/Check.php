<?php
/**
 * Runs a plugin's static checks.
 *
 * @package PlinthStack\PluginKit
 */

namespace PlinthStack\PluginKit;

use Closure;

/**
 * The checks the static workflow runs, in one command, so a plugin gets the same result before a push.
 */
class Check {

	/**
	 * Runs every check in the current folder, and lists the results at the end.
	 *
	 * @param bool $js Whether to run the npm checks; a plugin without a package.json has none.
	 * @return int Exit code: 1 when a check failed.
	 */
	public static function run( bool $js ): int {
		$github  = 'true' === getenv( 'GITHUB_ACTIONS' );
		$results = array();
		$failed  = false;
		foreach ( self::checks( $js && is_file( 'package.json' ) ) as $name => $check ) {
			fwrite( STDOUT, ( $github ? '::group::' : "\n== " ) . "{$name}\n" );
			$passed = 0 === ( $check instanceof Closure ? $check() : self::start( $check ) );
			if ( $github ) {
				fwrite( STDOUT, "::endgroup::\n" . ( $passed ? '' : "::error::{$name} failed\n" ) );
			}
			$results[] = ( $passed ? 'ok   ' : 'FAIL ' ) . $name;
			$failed    = $failed || ! $passed;
		}
		fwrite( STDOUT, "\n" . implode( "\n", $results ) . "\n" );
		return $failed ? 1 : 0;
	}

	/**
	 * Returns each check, as a command or as a function that returns an exit code.
	 *
	 * @param bool $js Whether to include the npm checks.
	 * @return array<string, list<string>|Closure(): int>
	 */
	private static function checks( bool $js ): array {
		$composer = Process::composer();
		$checks   = array(
			'plugin-kit.json'         => fn() => Cli::run( array( 'plugin-kit', 'validate' ) ),
			'Generated files'         => fn() => Cli::run( array( 'plugin-kit', 'sync', '--check' ) ),
			'Versions'                => fn() => Cli::run( array( 'plugin-kit', 'version' ) ),
			'PHP lint'                => array( ...$composer, 'run-script', 'lint' ),
			'PHP analysis'            => array( ...$composer, 'run-script', 'analyze' ),
			'Composer security audit' => array( ...$composer, 'audit' ),
		);
		if ( ! $js ) {
			return $checks;
		}
		$checks['JavaScript lint'] = array( 'npm', 'run', 'lint:js' );
		$checks['Style lint']      = array( 'npm', 'run', 'lint:css' );
		// npm reports a file that isn't valid JSON.
		$package = json_decode( (string) file_get_contents( 'package.json' ), true );
		if ( is_array( $package ) && is_array( $package['scripts'] ?? null ) && isset( $package['scripts']['test:js'] ) ) {
			$checks['JavaScript tests'] = array( 'npm', 'run', 'test:js' );
		}
		$checks['Build']              = array( 'npm', 'run', 'build' );
		$checks['npm security audit'] = array( 'npm', 'audit', '--audit-level=high' );
		return $checks;
	}

	/**
	 * Runs a command with its output shown as it comes.
	 *
	 * @param array $command The command and its arguments.
	 * @return int Its exit code.
	 *
	 * @phpstan-param list<string> $command
	 */
	private static function start( array $command ): int {
		// Composer stops a script after 5 minutes otherwise.
		$process = proc_open( $command, array( STDIN, STDOUT, STDERR ), $pipes, null, array( 'COMPOSER_PROCESS_TIMEOUT' => '0' ) + getenv() );
		return is_resource( $process ) ? proc_close( $process ) : 1;
	}
}
