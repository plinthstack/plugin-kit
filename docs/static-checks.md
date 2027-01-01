# Run the static checks

`composer run check` in a plugin runs every check below and ends with one line for each. The static workflow runs the same script, so a plugin gets the same result before a push as in CI.

A plugin's `composer.json` needs these scripts. Composer stops a script after 5 minutes without the first line of `check`:

```json
"scripts": {
	"check": [
		"Composer\\Config::disableProcessTimeout",
		"plugin-kit check"
	],
	"lint": "phpcs",
	"analyze": "phpstan analyse --memory-limit=1G"
}
```

Run `composer install` and `npm ci` first. A failed check doesn't stop the later ones:

| Check | Runs |
|---|---|
| `plugin-kit.json` | `plugin-kit validate` |
| Generated files | [`plugin-kit sync --check`](generate-files.md) |
| Versions | [`plugin-kit version`](release.md#check-the-version) |
| PHP lint | `composer run lint` |
| PHP analysis | `composer run analyze` |
| Composer security audit | `composer audit` |
| JavaScript lint | `npm run lint:js` |
| Style lint | `npm run lint:css` |
| JavaScript tests | `npm run test:js`, when `package.json` has that script |
| Build | `npm run build` |
| npm security audit | `npm audit --audit-level=high` |

**The plugin defines those composer and npm scripts**, so it keeps its own build entry points. The npm checks are skipped in a plugin without a `package.json`. One that has it only for other tools, such as wp-env, uses `plugin-kit check --no-js` in its `check` script.

## In CI

```yaml
jobs:
  static:
    uses: plinthstack/plugin-kit/.github/workflows/static.yml@v1
```

Until the kit's first release, use `@main` instead of `@v1`.

The workflow installs the Composer packages, and the npm packages when there is a `package.json`, then runs `composer run check`. The PHP checks still run after a failed `npm ci`.

| Input | Default | Purpose |
|---|---|---|
| `working-directory` | `.` | The plugin's folder in the repository |
| `php-version` | `requires_php` | PHP version for the job |
| `node-version` | the plugin's `.nvmrc` | Node version for the job |

## The `ws` override

**Every plugin that installs the npm package needs this override in its `package.json`**, or `npm audit --audit-level=high` fails. The package brings wp-env, whose Playground dependency pins `ws` 8.23.2, which has high-severity advisories:

```json
"overrides": { "@wordpress/env": { "ws": "^8.23.4" } }
```

In a plugin that already has a `package-lock.json`, run `npm audit fix` after adding it, or npm keeps the older, vulnerable Playground packages.
