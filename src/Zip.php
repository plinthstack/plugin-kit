<?php
/**
 * Builds a plugin's release zip.
 *
 * @package PlinthStack\PluginKit
 */

namespace PlinthStack\PluginKit;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use SplFileInfo;
use stdClass;
use ZipArchive;

/**
 * Packs the committed files that `.gitattributes` doesn't leave out, the built assets and the runtime Composer packages.
 *
 * The files are put together in a temporary folder, since a `--no-dev` install in the plugin would remove the kit itself.
 */
class Zip {

	/**
	 * Builds `dist/<slug>.zip`.
	 *
	 * @param string $dir The plugin's folder.
	 * @return string[] The zip's path, relative to the plugin, and a note on files that aren't committed.
	 * @throws RuntimeException When the plugin isn't ready to be packed, or a step fails.
	 */
	public static function build( string $dir ): array {
		$problems = Validate::errors( "{$dir}/plugin-kit.json" );
		if ( $problems ) {
			throw new RuntimeException( implode( "\n", $problems ) );
		}
		$slug = Extensions::json( "{$dir}/plugin-kit.json" )->slug;
		if ( ! is_string( $slug ) || ! class_exists( ZipArchive::class ) ) {
			throw new RuntimeException( 'Building a zip needs PHP\'s zip extension' );
		}

		// Composer installs the working copy's lock file, so a changed one would ship versions no commit records.
		if ( '' !== self::run( array( 'git', 'status', '--porcelain', 'composer.lock' ), $dir ) ) {
			throw new RuntimeException( 'composer.lock has changes that aren\'t committed; commit it first' );
		}

		$temp = sys_get_temp_dir() . '/plugin-kit-' . bin2hex( random_bytes( 8 ) );
		try {
			$stage = "{$temp}/{$slug}";
			self::must( mkdir( $stage, 0777, true ), $stage );
			self::run( array( 'git', 'archive', '--output', "{$temp}/files.tar", 'HEAD', '.' ), $dir );
			self::run( array( 'tar', '-xf', "{$temp}/files.tar", '-C', $stage ), $dir );
			self::refuse_submodules( $dir, $stage );
			self::add_build( $dir, $stage );
			self::add_packages( $dir, $stage );

			self::must( is_dir( "{$dir}/dist" ) || mkdir( "{$dir}/dist" ), 'dist' );
			self::pack( $temp, $slug, "{$dir}/dist/{$slug}.zip" );
		} finally {
			self::remove( $temp );
		}
		$loose = rtrim( self::run( array( 'git', 'status', '--porcelain', '.' ), $dir ) );
		return array_filter( array( "Wrote dist/{$slug}.zip", '' === $loose ? '' : "These changes aren't committed, so they aren't in it:\n{$loose}" ) );
	}

	/**
	 * Stops on a git submodule, which `git archive` packs as an empty folder.
	 *
	 * @param string $dir   The plugin's folder.
	 * @param string $stage The folder being packed.
	 * @throws RuntimeException When one would be packed.
	 */
	private static function refuse_submodules( string $dir, string $stage ): void {
		preg_match_all( '/^160000 \S+ \d\t(.+)$/m', self::run( array( 'git', 'ls-files', '--stage', '.' ), $dir ), $found );
		foreach ( $found[1] as $path ) {
			if ( is_dir( "{$stage}/{$path}" ) ) {
				throw new RuntimeException( "{$path}: is a git submodule, which can't be packed; install it with Composer or mark it export-ignore" );
			}
		}
	}

	/**
	 * Copies the built assets, which git ignores.
	 *
	 * @param string $dir   The plugin's folder.
	 * @param string $stage The folder being packed.
	 * @throws RuntimeException When the plugin has a build script but no build.
	 */
	private static function add_build( string $dir, string $stage ): void {
		if ( is_dir( "{$dir}/build" ) && self::files( "{$dir}/build" ) ) {
			// Some of it can be committed, and already be there.
			self::remove( "{$stage}/build" );
			self::copy( "{$dir}/build", "{$stage}/build" );
			return;
		}
		$scripts = is_file( "{$dir}/package.json" ) ? Extensions::json( "{$dir}/package.json" )->scripts ?? null : null;
		if ( $scripts instanceof stdClass && isset( $scripts->build ) ) {
			throw new RuntimeException( 'build/ is missing or empty; run npm run build first' );
		}
	}

	/**
	 * Installs the runtime Composer packages and the autoloader, when the plugin has either.
	 *
	 * @param string $dir   The plugin's folder.
	 * @param string $stage The folder being packed.
	 * @throws RuntimeException When the kit would be packed.
	 */
	private static function add_packages( string $dir, string $stage ): void {
		if ( '' === self::run( array( 'git', 'ls-files', 'composer.json' ), $dir ) ) {
			return;
		}
		// Read from the commit, since the plugin can keep the file out of its zip.
		$ships = is_file( "{$stage}/composer.json" );
		self::must( false !== file_put_contents( "{$stage}/composer.json", self::run( array( 'git', 'show', 'HEAD:./composer.json' ), $dir ) ), 'composer.json' );
		$composer = Extensions::json( "{$stage}/composer.json" );
		$packages = array_filter( array_keys( (array) ( $composer->require ?? array() ) ), fn( $name ) => str_contains( (string) $name, '/' ) );
		if ( in_array( 'plinthstack/plugin-kit', $packages, true ) ) {
			throw new RuntimeException( 'composer.json: move plinthstack/plugin-kit to require-dev, or it ships with the plugin' );
		}
		if ( $packages || isset( $composer->autoload ) ) {
			self::install( $dir, $stage );
		}
		if ( ! $ships ) {
			unlink( "{$stage}/composer.json" );
		}
	}

	/**
	 * Runs Composer in the folder being packed, without dev packages and the plugin's scripts, which can need them.
	 *
	 * @param string $dir   The plugin's folder.
	 * @param string $stage The folder being packed.
	 * @throws RuntimeException When there is no lock file, or the install fails.
	 */
	private static function install( string $dir, string $stage ): void {
		if ( ! is_file( "{$dir}/composer.lock" ) ) {
			throw new RuntimeException( 'composer.lock is missing; run composer install first' );
		}
		self::must( copy( "{$dir}/composer.lock", "{$stage}/composer.lock" ), 'composer.lock' );
		// A package from a local folder is copied, not linked.
		$environment = array( 'COMPOSER_MIRROR_PATH_REPOS' => '1' );
		if ( is_file( "{$dir}/auth.json" ) && false === getenv( 'COMPOSER_AUTH' ) ) {
			$environment['COMPOSER_AUTH'] = (string) file_get_contents( "{$dir}/auth.json" );
		}
		// Composer sets the variable when it runs this command; its file may not be executable.
		$binary = getenv( 'COMPOSER_BINARY' );
		self::run(
			array_merge(
				$binary ? array( PHP_BINARY, $binary ) : array( 'composer' ),
				array( 'install', '--quiet', '--no-dev', '--no-scripts', '--prefer-dist', '--optimize-autoloader', '--no-interaction', '--no-progress' )
			),
			$stage,
			$environment,
			'composer install'
		);
		unlink( "{$stage}/composer.lock" );
	}

	/**
	 * Writes the zip, with every file under a folder named after the plugin.
	 *
	 * @param string $temp The temporary folder.
	 * @param string $slug The plugin's slug.
	 * @param string $path The zip's path.
	 * @throws RuntimeException When it can't be written.
	 */
	private static function pack( string $temp, string $slug, string $path ): void {
		$files = array();
		foreach ( self::files( "{$temp}/{$slug}" ) as $file ) {
			$name = substr( $file->getPathname(), strlen( $temp ) + 1 );
			if ( $file->isLink() && ! $file->isFile() ) {
				throw new RuntimeException( "{$name}: is a link to a folder or to nothing, which can't be packed" );
			}
			// Composer clones a package that has no archive, history included.
			if ( $file->isFile() && ! preg_match( '#/\.(git|hg|svn)(/|$)#', $name ) ) {
				$files[] = $name;
			}
		}
		sort( $files );

		$zip = new ZipArchive();
		if ( true !== $zip->open( $path, ZipArchive::CREATE | ZipArchive::OVERWRITE ) ) {
			throw new RuntimeException( "{$path}: could not be written" );
		}
		foreach ( $files as $file ) {
			self::must( $zip->addFile( "{$temp}/{$file}", $file ), $file );
		}
		if ( ! $zip->close() ) {
			throw new RuntimeException( "{$path}: could not be written" );
		}
	}

	/**
	 * Copies a folder.
	 *
	 * @param string $from The folder.
	 * @param string $to   Its new path.
	 * @throws RuntimeException When a file can't be copied.
	 */
	private static function copy( string $from, string $to ): void {
		self::must( mkdir( $to, 0777, true ), $to );
		foreach ( self::files( $from ) as $file ) {
			$name = substr( $file->getPathname(), strlen( $from ) );
			if ( $file->isLink() && ! $file->isFile() ) {
				throw new RuntimeException( basename( $from ) . "{$name}: is a link to a folder or to nothing, which can't be packed" );
			}
			self::must( $file->isDir() ? mkdir( $to . $name ) : copy( $file->getPathname(), $to . $name ), basename( $from ) . $name );
		}
	}

	/**
	 * Stops when a file operation failed, so that an incomplete zip is never reported as written.
	 *
	 * @param bool   $done Whether it worked.
	 * @param string $path The file or folder.
	 * @throws RuntimeException When it didn't.
	 */
	private static function must( bool $done, string $path ): void {
		if ( ! $done ) {
			throw new RuntimeException( "{$path}: could not be packed" );
		}
	}

	/**
	 * Deletes a folder.
	 *
	 * @param string $dir The folder.
	 */
	private static function remove( string $dir ): void {
		if ( ! is_dir( $dir ) ) {
			return;
		}
		foreach ( array_reverse( self::files( $dir ) ) as $file ) {
			$file->isDir() && ! $file->isLink() ? rmdir( $file->getPathname() ) : unlink( $file->getPathname() );
		}
		rmdir( $dir );
	}

	/**
	 * Lists everything in a folder, each folder before its content.
	 *
	 * @param string $dir The folder.
	 * @return list<SplFileInfo>
	 */
	private static function files( string $dir ): array {
		$files = array();
		foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::SELF_FIRST ) as $file ) {
			if ( $file instanceof SplFileInfo ) {
				$files[] = $file;
			}
		}
		return $files;
	}

	/**
	 * Runs a command without a shell.
	 *
	 * @param array                 $command     The command and its arguments.
	 * @param string                $dir         Where to run it.
	 * @param array<string, string> $environment Extra environment variables.
	 * @param string                $name        What to call it when it fails; its first two words by default.
	 * @return string Its output.
	 * @throws RuntimeException With the command's output, when it fails.
	 *
	 * @phpstan-param list<string> $command
	 */
	private static function run( array $command, string $dir, array $environment = array(), string $name = '' ): string {
		$process = proc_open(
			$command,
			array(
				1 => array( 'pipe', 'w' ),
				2 => STDERR,
			),
			$pipes,
			$dir,
			$environment + getenv()
		);
		$output  = is_resource( $process ) ? (string) stream_get_contents( $pipes[1] ) : '';
		if ( ! is_resource( $process ) || 0 !== proc_close( $process ) ) {
			throw new RuntimeException( ( '' === $name ? implode( ' ', array_slice( $command, 0, 2 ) ) : $name ) . " failed:\n" . trim( $output ) );
		}
		return $output;
	}
}
