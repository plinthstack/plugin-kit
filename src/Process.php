<?php
/**
 * Commands the kit starts.
 *
 * @package PlinthStack\PluginKit
 */

namespace PlinthStack\PluginKit;

/**
 * Finds the programs the kit runs.
 */
class Process {

	/**
	 * Returns the command that starts Composer.
	 *
	 * @return list<string>
	 */
	public static function composer(): array {
		// Composer sets the variable when it runs the kit; its file may not be executable.
		$binary = getenv( 'COMPOSER_BINARY' );
		return $binary ? array( PHP_BINARY, $binary ) : array( 'composer' );
	}
}
