# plugin-kit
Shared tooling and scaffold for PlinthStack WordPress plugins

## Requirements

- PHP 8.1 or later, and Node 22.22.2+, 24.15+ or 26+ for the npm package.
- The kit brings PHPCS, PHPStan, PHPUnit 9 with the Yoast polyfills, and their extensions, so a plugin requires none of them itself (PHPCompatibility 10 is an opt-in; see PHPCS below). Its `composer.json` needs this `config`:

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

## Usage

### Validate plugin-kit.json

`vendor/bin/plugin-kit validate [path]` checks a plugin's `plugin-kit.json` (default `./plugin-kit.json`) against the schema and exits 1 with one line per problem.

Add `"$schema": "./vendor/plinthstack/plugin-kit/schema/plugin-kit.schema.json"` to the file for editor hints.

### Generate files

`vendor/bin/plugin-kit sync` writes the files that can't include the kit's config, and keeps the plugin's versions and name the same everywhere, from the kit's templates and the plugin's `plugin-kit.json`. Run it from the plugin's folder after changing `plugin-kit.json` or updating the kit, and commit the result.

| File | Uses from `plugin-kit.json` |
|---|---|
| `.editorconfig` | Nothing |
| `.gitattributes` | Nothing. It keeps development files, including `src/`, out of the release zip |
| `.gitignore` | Nothing |
| `.nvmrc` | Nothing. It holds the Node version the kit supports |
| `.php-version` | `requires_php` |
| `.wp-env.json` | `requires_wp` as `core`, `requires_php` as `phpVersion` |
| `composer.json` | `requires_php` as `require.php` and `config.platform.php`. Run `composer update` after it changes |
| `uninstall.php` | `prefix`, `namespace`. Its local section starts with an example that deletes one option on every site; replace it with the plugin's own cleanup. WordPress runs this file instead of a `register_uninstall_hook()` callback, so move that cleanup here too |
| `phpunit.xml.dist` | Nothing. It runs the `*Test.php` files anywhere in `tests/` |

**In files the plugin writes itself, `sync` sets only these values.** It keeps the line's spacing and everything else. It finds plugin headers as WordPress does, and sets every `<config>` line with the name, since PHPCS uses the last one. When a line is missing, `sync` stops and prints the line to add.

| File | Lines |
|---|---|
| `<slug>.php` | `Plugin Name`, `Requires at least`, `Requires PHP`, `Text Domain` |
| `readme.txt` | The `=== Name ===` title, `Requires at least`, `Tested up to`, `Requires PHP` |
| `phpcs.xml` | `minimum_wp_version`, `testVersion` |

**A plugin's own lines go in a local section**, which `sync` never changes. `.nvmrc` and `.php-version` hold one value, so they have none and `sync` always sets them:

```ini
# plugin-kit:local rules
[*.txt]
indent_size = 8
# plugin-kit:end rules
```

- A change outside the section is overwritten by the next `sync`.
- `sync` writes nothing at all when it finds a file it didn't generate where a local section belongs, or a local section the template no longer has. It names the file and says what to do.
- `plugin-kit sync --check` writes nothing and exits 1 with one line per problem. The static workflow runs it.

**JSON files have no comments, so they have no local section.** `sync` sets only the keys in the table above and leaves every other key to the plugin, in a file the plugin wrote itself too. For settings on one computer, such as another WordPress version, use `.wp-env.override.json`.

### Check the version

`vendor/bin/plugin-kit version [tag]` prints the plugin's version. It exits 1 unless these agree, and name the tag when there is one, with or without a leading `v`:

1. The `Version` header in `<slug>.php`.
2. `define( '<PREFIX>_VERSION', '…' );` in the same file.
3. The `Stable tag` in `readme.txt`.

### Build the release zip

`vendor/bin/plugin-kit zip` writes `dist/<slug>.zip`. Run it from the plugin's folder after `composer install` and `npm run build`. The zip holds:

1. The committed files, without those `.gitattributes` marks `export-ignore`. It lists changes that aren't committed, since they are left out.
2. `build/`.
3. `vendor/` with the runtime Composer packages and an optimized autoloader, when `composer.json` has either. The plugin's own `vendor/` doesn't change.

- It needs git, Composer and PHP's zip extension.
- It stops, and writes no zip, when `build/` is empty, `composer.lock` has changes that aren't committed, or the plugin holds a submodule or a link to a folder.
- The plugin's Composer scripts don't run, and a runtime package can't come from a relative `path` repository.

### Extend the kit from another package

A Composer package adds its own templates and `plugin-kit.json` keys through its `composer.json`. They work in every plugin that installs the package:

```json
"extra": {
	"plugin-kit": {
		"schema": "schema.json",
		"templates": {
			"docs/links.md": "templates/links.md"
		}
	}
}
```

| Key | Holds |
|---|---|
| `templates` | Each file to write, relative to the plugin, and its template, relative to the package |
| `lines` | Each file the plugin writes itself, and a template of the lines to keep current in it. A file's path can use a placeholder, as in `{{ slug }}.php` |
| `schema` | A JSON Schema file. Only its `properties` and `required` are read, and a property can use the kit's `#/definitions/version` |

- `{{ docs_url }}` in a template becomes the value of `docs_url`, which must be one line of text. A placeholder without a value stops `sync`. GitHub's `${{ … }}` stays as it is.
- A local section is a `plugin-kit:local <name>` line and a `plugin-kit:end <name>` line, each in a comment of the file's format. Names use letters, digits, `_` and `-`. Lines between them in the template are only the first content.
- In a `.json` file, `sync` sets each key whose name or value in the template has a placeholder, at any depth. The other keys are only the first content.
- Each line in a `lines` template has one placeholder. In an XML file it sets an attribute, such as `value="{{ requires_wp }}"`. Several packages can set lines in one file.
- Two packages that write the same file, set the same line or declare the same key stop every command with an error naming both.

`tests/sync/extension/` is a working example.

### PHPCS

A plugin's `phpcs.xml` includes the shared ruleset, then adds its own values:

```xml
<file>.</file>
<arg name="basepath" value="."/>
<rule ref="vendor/plinthstack/plugin-kit/phpcs/ruleset.xml"/>
<config name="minimum_wp_version" value="6.7"/>
<config name="text_domain" value="plinthstack-demo"/>
<config name="testVersion" value="8.1-"/>
```

- `plugin-kit sync` sets `minimum_wp_version` and `testVersion`. Without `testVersion`, PHPCompatibility stops with an internal error.
- Rules added after the include override the kit's.
- The kit sets no `<config>` values, since PHPCS would let them override the plugin's.
- For PHPCompatibility 10's PHP 8 checks, also require `"phpcompatibility/php-compatibility": "^10.0@alpha"`.

#### Complexity limits

The ruleset limits each function's cyclomatic complexity and nesting:

| Sniff | Warning above | Warning property | Error above | Error property |
|---|---|---|---|---|
| `Generic.Metrics.CyclomaticComplexity` | 10 | `complexity` | 20 | `absoluteComplexity` |
| `Generic.Metrics.NestingLevel` | 5 | `nestingLevel` | 10 | `absoluteNestingLevel` |

`phpcs` exits non-zero on warnings and errors alike, so both fail a plugin's `phpcs` run. A plugin changes a limit with a `<property>` on the sniff, after the include.

### PHPStan

A plugin's `phpstan.neon.dist` includes the base config (`level: max` and the WordPress test-suite stubs), then lists its own `paths`:

```neon
includes:
	- vendor/plinthstack/plugin-kit/phpstan/base.neon

parameters:
	paths:
		- plinthstack-demo.php
		- inc
```

- `phpstan/extension-installer` loads the WordPress and PHPUnit extensions.
- A plugin's own `scanFiles` add to the kit's.
- Run it with `vendor/bin/phpstan analyse --memory-limit=1G`; the WordPress stubs need more than PHP's default 128M.

### Prettier

The npm package brings Prettier (the `wp-prettier` fork, as `@wordpress/scripts` uses) and the WordPress config. A plugin's `.prettierrc.js` re-exports it:

```js
module.exports = require( '@plinthstack/plugin-kit/prettier' );
```

In a plugin whose `package.json` sets `"type": "module"`, name the file `.prettierrc.cjs`, or Prettier and ESLint stop with `module is not defined in ES module scope`.

If the plugin lists its own `prettier`, alias it to `wp-prettier` with the same range as the kit's `prettier` dependency. Otherwise npm dedupes the kit's fork onto upstream Prettier, which warns `Ignored unknown option { parenSpacing: … }` and formats without paren spacing.

To change an option, spread the kit's config first. A plugin that sets its own `overrides` spreads the kit's `overrides` into it too, or stylesheets lose their settings:

```js
module.exports = {
	...require( '@plinthstack/plugin-kit/prettier' ),
	printWidth: 100,
};
```

### ESLint

The npm package brings ESLint 9 and WordPress's recommended flat config. A plugin's `eslint.config.mjs` spreads it, then adds its own rules:

```js
import kit from '@plinthstack/plugin-kit/eslint';

export default [ ...kit, { rules: { 'no-console': 'off' } } ];
```

- It runs Prettier as the `prettier/prettier` rule and turns off the style rules Prettier owns.
- That rule reads the Prettier config once, from the folder ESLint runs in, so Prettier `overrides` for JS files do not reach it. Run ESLint from the plugin root.
- It skips `build/` and `vendor/` folders at any depth.
- ESLint stays on 9 until the plugins inside `@wordpress/eslint-plugin` accept 10; with 10, npm installs a second ESLint and plugins still run 9.

### Stylelint

The npm package brings stylelint 18 and WordPress's stylelint config, with its SCSS rules for `.scss` files. A plugin's `.stylelintrc.json` extends it, then adds its own rules:

```json
{
	"extends": "@plinthstack/plugin-kit/stylelint",
	"rules": { "color-named": null }
}
```

- `stylelint --fix` output passes the kit's Prettier check, so the two never undo each other.
- It skips `build/` and `vendor/` folders at any depth, so a plugin inside a folder named `build` or `vendor` is skipped entirely.
- A plugin that sets its own `ignoreFiles` replaces the kit's, so it lists `/**/build/**` and `/**/vendor/**` again, with the leading slash.
- Stylelint stays on 18, the version `@wordpress/stylelint-config` requires.

### Pre-commit checks

The npm package brings lint-staged, husky and a lint-staged config. **It checks staged files and never rewrites them:**

| Staged files | Check |
|---|---|
| `*.php` | `vendor/bin/phpcs`, with the plugin's `phpcs.xml` |
| `*.js`, `*.jsx`, `*.mjs`, `*.cjs`, `*.ts`, `*.tsx` | ESLint, with no warnings allowed |
| `*.css`, `*.scss` | Stylelint, then `prettier --check` on files outside `build/` and `vendor/` |

A plugin's `.lintstagedrc.cjs` re-exports the config; the `.cjs` name loads whether or not its `package.json` sets `"type": "module"`:

```js
module.exports = require( '@plinthstack/plugin-kit/lint-staged' );
```

Its `package.json` sets `"prepare": "husky || true"` under `scripts`, and its `.husky/pre-commit` holds one line, `lint-staged`.

- The hook starts working after the next plain `npm install`, which runs `prepare`.
- `|| true` keeps an install without dev dependencies, such as `npm ci --omit=dev`, from failing on the missing `husky`.
- Husky installs the hook only when the plugin folder is the git repository's root; inside a larger repo it installs nothing.

### Playwright

The npm package brings Playwright, WordPress's e2e test utils and a config. A plugin's `playwright.config.js` adds its test folder:

```js
module.exports = {
	...require( '@plinthstack/plugin-kit/playwright' ),
	testDir: './tests/e2e',
};
```

Its `package.json` sets `"test:e2e": "playwright test"` under `scripts`. Traces and screenshots of failed tests go in `artifacts/`, which the generated `.gitignore` lists. Before the first run on a computer, install the browser with `npx playwright install chromium`.

- Tests run as the admin on `http://localhost:8888`, wp-env's default, or on `WP_ENV_PORT`'s port. Set `WP_BASE_URL` for any other address. For an HTTPS site with a self-signed certificate, also set `NODE_EXTRA_CA_CERTS` to the certificate's file, or the login fails.
- If nothing runs there, the setup runs `npm run wp-env start` and waits for it to finish.
- PHPUnit in wp-env wipes the site it runs on: content, theme and active plugins. Run `npx wp-env reset development` before browser tests on that site.
- Tests change that site's content. To keep them off the development site, set `WP_BASE_URL=http://localhost:8889`, the separate test site wp-env still starts unless `testsEnvironment` is `false`.
- A plugin that lists its own `@playwright/test` or `@wordpress/e2e-test-utils-playwright` removes them. Two copies of Playwright stop every test with `Requiring @playwright/test second time`.
- ESLint accepts imports of both packages in an `e2e` folder.

### Static checks workflow

A plugin's CI calls the reusable workflow:

```yaml
jobs:
  static:
    uses: plinthstack/plugin-kit/.github/workflows/static.yml@v1
    with:
      js-tests: true
```

`@v1` exists from the kit's first release; until then, use `@main`. The job runs these in order. A failed check does not stop the later ones, so one run reports them all; a failed `composer install` or `npm ci` skips only the checks that need it:

1. Reads `requires_php` from `plugin-kit.json`.
2. Validates `plugin-kit.json` with `plugin-kit validate`, after `composer install`, then checks the generated files with `plugin-kit sync --check`.
3. Fails unless the plugin's [versions agree](#check-the-version).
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

### Tests workflow

A plugin's CI calls the reusable workflow, and its release workflow adds `full: true`:

```yaml
jobs:
  tests:
    uses: plinthstack/plugin-kit/.github/workflows/tests.yml@v1
```

Each row runs these in order:

1. `npm run wp-env start`. The npm package brings `@wordpress/env`.
2. `npm run build`, then `npm run test:e2e` with the [Playwright config](#playwright), except on a multisite row. Traces and screenshots of failed tests are kept as an artifact for 7 days.
3. `npm run test:php`, or `npm run test:php:multisite` on a multisite row. It comes last because it wipes the site.

**The plugin defines those scripts.** One without browser tests sets `e2e: false`; otherwise its rows fail on the missing `test:e2e` script.

| Rows | When |
|---|---|
| The newest point release of `requires_wp`, with `requires_php` | Always |
| Latest WordPress with latest PHP | Always |
| Latest WordPress with latest PHP, multisite | Unless `multisite: false` |
| `requires_wp` with latest PHP, latest WordPress with `requires_php` | With `full: true` |
| WordPress trunk with latest PHP, allowed to fail | With `full: true` |

Versions come from api.wordpress.org and php.net when the job runs; a PHP release without wordpress Docker images yet falls back to the previous minor. Row names change with them, so a branch rule requires the `tests / Result` check, which fails when any row but trunk fails.

| Input | Default | Purpose |
|---|---|---|
| `working-directory` | `.` | The plugin's folder in the repository |
| `full` | `false` | Adds the `full: true` rows above |
| `multisite` | `true` | `false` drops the multisite row |
| `e2e` | `true` | `false` skips the browser tests |
| `include` | `[]` | Extra rows as JSON, such as `[{"wp": "6.8", "php": "8.3", "multisite": true}]`; `floor` and `latest` work as versions |
| `exclude` | `[]` | Rows to drop, in the same form |
| `node-version` | the plugin's `.nvmrc` | Node version for the job |

**Every plugin with wp-env needs this override in its `package.json`**, or `npm audit --audit-level=high` in the static workflow fails. wp-env's Playground dependency pins `ws` 8.23.2, which has high-severity advisories:

```json
"overrides": { "@wordpress/env": { "ws": "^8.23.4" } }
```

In a plugin that already has a `package-lock.json`, run `npm audit fix` after adding it, or npm keeps the older, vulnerable Playground packages.

### Database workflow

wp-env runs only MariaDB, so this workflow covers MySQL. It runs the plugin's PHPUnit tests on each database, on the latest WordPress and PHP, first on single site and then on multisite:

```yaml
jobs:
  database:
    uses: plinthstack/plugin-kit/.github/workflows/database.yml@v1
```

| Input | Default | Purpose |
|---|---|---|
| `working-directory` | `.` | The plugin's folder in the repository |
| `databases` | `["mysql:5.5", "mysql:latest", "mariadb:latest"]` | The Docker images to test on; set the whole list to add or drop one |
| `multisite` | `true` | `false` skips the multisite run |

- It runs `vendor/bin/phpunit` outside wp-env, with the plugin copied to `wp-content/plugins/<slug>`. The test bootstrap must find WordPress's test library through `WP_TESTS_DIR`.
- It doesn't read `.wp-env.json`, so tests that need another plugin or a constant set there fail.
- `TEST_DATABASE` holds the image name, for a test that depends on the database.
- A branch rule requires the `database / Result` check, since the other names change with `databases`.

### Plugin Check workflow

This workflow builds the release zip with [`plugin-kit zip`](#build-the-release-zip) and runs [Plugin Check](https://wordpress.org/plugins/plugin-check/), which wordpress.org runs on submissions, on its content. An error fails the job; a warning only shows on the run:

```yaml
jobs:
  plugin-check:
    uses: plinthstack/plugin-kit/.github/workflows/plugin-check.yml@v1
```

| Input | Default | Purpose |
|---|---|---|
| `working-directory` | `.` | The plugin's folder in the repository |
| `js` | `true` | `false` skips `npm ci` and `npm run build` |
| `node-version` | the plugin's `.nvmrc` | Node version for the job |
| `ignore-codes` | none | Plugin Check codes to ignore, separated by commas |

- It runs the latest Plugin Check on the latest WordPress, so a new release of either can add errors. After a WordPress release, it fails until `tested_up_to` in `plugin-kit.json` is raised and `plugin-kit sync` is run.
- A branch rule requires the `plugin-check / Plugin Check` check.

### Release workflow

Pushing a version tag builds the release zip and attaches it to a GitHub release. With `wordpress-org: true` it is published on wordpress.org first:

```yaml
on:
  push:
    tags: [ 'v*' ]

jobs:
  release:
    permissions:
      contents: write
    uses: plinthstack/plugin-kit/.github/workflows/release.yml@v1
    with:
      wordpress-org: true
    secrets: inherit
```

It stops before publishing anything when the tag doesn't name the [plugin's version](#check-the-version), or the version is older than the one live on wordpress.org.

| Input | Default | Purpose |
|---|---|---|
| `working-directory` | `.` | The plugin's folder in the repository |
| `js` | `true` | `false` skips `npm ci` and `npm run build` |
| `node-version` | the plugin's `.nvmrc` | Node version for the job |
| `wordpress-org` | `false` | `true` also publishes on wordpress.org |
| `readme-only` | `false` | `true` updates only `readme.txt` and the `.wordpress-org` images on wordpress.org, and makes no release |
| `dry-run` | `false` | `true` builds and checks everything and lists the wordpress.org changes, but publishes nothing. It also runs without a tag |

To publish on wordpress.org:

1. Submit the plugin by hand once. wordpress.org opens its repository after the review.
2. Under **Settings → Environments**, create `wordpress-org` and add the secrets `SVN_USERNAME` and `SVN_PASSWORD`. wordpress.org has a separate SVN password in your profile there.
3. Add yourself as a required reviewer of that environment to approve each publication by hand.
4. Keep the banner, icon and screenshots in `.wordpress-org/`. The workflow deletes the ones on wordpress.org that aren't there.

**Between releases**, such as after a WordPress release, a second workflow started by hand updates the readme:

```yaml
on: workflow_dispatch

jobs:
  readme:
    permissions:
      contents: write
    uses: plinthstack/plugin-kit/.github/workflows/release.yml@v1
    with:
      readme-only: true
    secrets: inherit
```

It never uploads code, and stops when `Stable tag` isn't the version live on wordpress.org.

## Development

### Tests

`composer test` runs, in order:

1. PHPCS (`phpcs.xml`) and PHPStan (`phpstan.neon.dist`) on the kit's own PHP.
2. `plugin-kit` with no arguments (usage message) and `plugin-kit validate` against `tests/fixtures/`.
3. PHPCS and PHPStan against the sample plugins in `tests/phpcs/` and `tests/phpstan/`.
4. A self-test of `tests/phpstan-ids.php` for errors PHPStan reports outside any file.
5. `plugin-kit sync` in a throwaway plugin that installs the kit and the sample package in `tests/sync/extension/` through Composer. It needs `jq`.
6. `plugin-kit zip` in a throwaway plugin with a runtime package, compared with the list of files it should pack. It needs `jq` and `unzip`.

Run `vendor/bin/phpcs` or `vendor/bin/phpstan analyse --memory-limit=1G` to check the kit alone.

`npm test` runs, in order:

1. Prettier on the samples in `tests/prettier/`, with the kit's config and a plugin override, compared with each expected file.
2. ESLint on the samples in `tests/eslint/`, with the kit's config and a plugin override, compared with each expected list of rule IDs, then on a plugin-shaped folder to check it skips `build/` and `vendor/`.
3. Stylelint on the samples in `tests/stylelint/` the same way, then on Prettier-formatted stylesheets to check its fixes leave Prettier nothing to change.
4. Lint-staged in a throwaway git repo, staging the PHPCS, ESLint, stylelint and Prettier samples to check which commits it blocks. It needs `composer install` first.
5. The Playwright config, with each variable that changes its address, that it finds tests in a plugin's own `testDir`, and that it starts wp-env only when the site is down. No browser runs.
6. The static workflow's `plugin-kit.json` step and `plugin-kit version`, on copies of `tests/plugin` with versions changed or lines removed, then that every check is set to run after one fails and every zizmor suppression gives a reason.
7. The tests workflow's matrix step, with fixed versions and each input.
8. The release workflow's wordpress.org step, against a local Subversion repository. It needs `svn`, `svnadmin`, `rsync` and `zip`.
9. Every Markdown file's relative links, heading anchors and `path:line` references, and that the input tables above match the workflows, then the same check on a repo with one of each problem.

Suites 6 to 9 need the Go `yq` (mikefarah/yq) v4, not the Python one. All nine suites run even when one fails.

`tests/gate.sh` runs every CI check except Plugin Check, the release dry run and the WordPress and database test matrices, with the commands read from the workflow files. The sample plugin runs in a clean copy, as in CI. The script needs Composer, Docker, `gh` and `yq`, and switches to a supported Node version when nvm has one. PHP checks use the local PHP version, and it prints a note when that differs from CI's.

### CI

CI runs on every pull request and each push to `main`. `weekly.yml` also runs it on `main` every Monday at 04:00 UTC, so a new advisory shows up without a push. GitHub turns a scheduled workflow off after 60 days without repository activity; `gh workflow enable weekly.yml` turns it back on.

| Job | Checks |
|---|---|
| `php` | `composer validate --strict`, then `composer test` |
| `npm` | `composer install` (for the pre-commit test's PHPCS), `npm ci`, `npm test`, then the npm tarball holds exactly the paths in the job's expected list |
| `static` | `static.yml` on the sample plugin in `tests/plugin`, with `js-tests` on |
| `tests` | `tests.yml` on the sample plugin, with the default rows, browser tests included |
| `database` | `database.yml` on the sample plugin, with the default databases |
| `plugin-check` | `plugin-check.yml` on the sample plugin, without the rule that `Tested up to` names the latest WordPress |
| `release` | `release.yml` on the sample plugin as a dry run, without wordpress.org |
| `actionlint` | `.github/workflows/`; run it locally with `docker run --rm -v "$PWD":/repo -w /repo rhysd/actionlint:1.7.12` |
| `zizmor` | Security of `.github/`, including pinned actions with known vulnerabilities; run it locally with `GH_TOKEN="$(gh auth token)" docker run --rm -v "$PWD":/repo -w /repo -e GH_TOKEN ghcr.io/zizmorcore/zizmor:1.34.0 --strict-collection .github`. Suppress a finding with `# zizmor: ignore[<audit>] <reason>` on its line |

A new shared config goes in `package.json` `files` and `exports`, and, with every file path it packs, in the `npm` job's expected list.

`tests/plugin` installs a copy of the kit (`install-links=true`), so its `package-lock.json` keeps the kit's dependency versions from when it was last written. When the kit's npm dependencies change, delete `tests/plugin/package-lock.json` and `tests/plugin/node_modules`, then run `npm install` there; a plain `npm install` keeps the old lock. When the `static` job's npm audit fails, run `npm audit fix` there.

### Dependencies

- Dependabot checks the Composer, npm and GitHub Actions dependencies weekly, for releases at least 7 days old. Each ecosystem gets one PR for its minor and patch updates, and one PR per major update. Composer and npm security updates skip the wait.
- Every action is pinned to a commit SHA with its release in a comment, and Dependabot updates both. The comment uses the release's exact name, such as `v7.0.1` or `2.41.0`. GitHub sends no security alerts for actions pinned this way; the `zizmor` job fails on a vulnerable one instead, and the fix is to change the pin.
- The actionlint and zizmor images are pinned by tag and digest in `ci.yml` and bumped by hand, since Dependabot skips `docker://` references.
- Dependabot skips major versions of ESLint, stylelint and stylelint-scss (see ESLint and Stylelint above) and of PHPUnit, which the WordPress test library needs at 9.
