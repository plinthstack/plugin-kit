<?php
/**
 * A file that sync writes.
 *
 * @package PlinthStack\PluginKit
 */

namespace PlinthStack\PluginKit;

use RuntimeException;

/**
 * Renders a generated file, and compares it with the one in the plugin.
 */
interface GeneratedFile {

	/**
	 * Returns the file's new content.
	 *
	 * @param string|null $current The file's content now; null when there is no file.
	 * @return string
	 * @throws RuntimeException When writing it would lose something the plugin owns.
	 */
	public function render( ?string $current ): string;

	/**
	 * Compares a file with what sync would write.
	 *
	 * @param string $current The file's content now.
	 * @return string[] One message per problem; empty when sync would change nothing.
	 * @throws RuntimeException When writing it would lose something the plugin owns.
	 */
	public function problems( string $current ): array;
}
