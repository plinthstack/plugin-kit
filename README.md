# plugin-kit

Shared tooling and scaffold for PlinthStack WordPress plugins: configs for the PHP, JavaScript and CSS checks, a command that generates a plugin's shared files and release zip, and GitHub workflows that check, test and release it.

## Requirements

- PHP 8.1 or later, and Node 22.22.2+, 24.15+ or 26+ for the npm package.
- The kit brings PHPCS, PHPStan, PHPUnit 9 with the Yoast polyfills, and their extensions, so a plugin requires none of them itself (PHPCompatibility 10 is [an opt-in](docs/php.md#phpcs)). Its `composer.json` needs this `config`:

  ```json
  "config": {
  	"allow-plugins": {
  		"dealerdirect/phpcodesniffer-composer-installer": true,
  		"phpstan/extension-installer": true
  	},
  	"platform": {
  		"php": "8.1"
  	}
  }
  ```

  `plugin-kit sync` keeps `platform.php` at the plugin's `requires_php`. Without it, Composer on a newer PHP installs packages that the tests can't load on the minimum version.

## Documentation

- [Use the kit in a plugin](docs/README.md)
- [Work on the kit](docs/development.md)
