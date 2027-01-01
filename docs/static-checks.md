# Run the static checks in CI

A plugin's CI calls the reusable workflow:

```yaml
jobs:
  static:
    uses: plinthstack/plugin-kit/.github/workflows/static.yml@v1
    with:
      js-tests: true
```

Until the kit's first release, use `@main` instead of `@v1`.

The job runs these in order. A failed check does not stop the later ones, so one run reports them all; a failed `composer install` or `npm ci` skips only the checks that need it:

1. Reads `requires_php` from `plugin-kit.json`.
2. Validates `plugin-kit.json` with `plugin-kit validate`, after `composer install`, then checks the generated files with `plugin-kit sync --check`.
3. Fails unless the plugin's [versions agree](release.md#check-the-version).
4. `composer run lint`, `composer run analyze`, then `composer audit`.
5. `npm ci`, `npm run lint:js`, `npm run lint:css`, `npm run test:js` (only with `js-tests: true`), `npm run build`, then `npm audit --audit-level=high`.

**The plugin defines those composer and npm scripts**, so it keeps its own build entry points.

| Input | Default | Purpose |
|---|---|---|
| `working-directory` | `.` | The plugin's folder in the repository |
| `php-version` | `requires_php` | PHP version for the job |
| `node-version` | the plugin's `.nvmrc` | Node version for the job |
| `js` | `true` | `false` skips every npm step |
| `js-tests` | `false` | `true` runs `npm run test:js` |

**Every plugin that installs the npm package needs this override in its `package.json`**, or `npm audit --audit-level=high` fails. The package brings wp-env, whose Playground dependency pins `ws` 8.23.2, which has high-severity advisories:

```json
"overrides": { "@wordpress/env": { "ws": "^8.23.4" } }
```

In a plugin that already has a `package-lock.json`, run `npm audit fix` after adding it, or npm keeps the older, vulnerable Playground packages.
