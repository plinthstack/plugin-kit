# Run the tests in CI

## WordPress and PHP versions

A plugin's CI calls the reusable workflow, and its release workflow adds `full: true`:

```yaml
jobs:
  tests:
    uses: plinthstack/plugin-kit/.github/workflows/tests.yml@v1
```

Until the kit's first release, use `@main` instead of `@v1`.

Each row runs these in order:

1. `npm run wp-env start`. The npm package brings `@wordpress/env`.
2. `npm run build`, then `npm run test:e2e` with the [Playwright config](browser-tests.md), except on a multisite row. Traces and screenshots of failed tests are kept as an artifact for 7 days.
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

## Databases

wp-env runs only MariaDB, so this workflow covers MySQL. It runs the plugin's PHPUnit tests on each database, on the latest WordPress and PHP, first on single site and then on multisite:

```yaml
jobs:
  database:
    uses: plinthstack/plugin-kit/.github/workflows/database.yml@v1
```

Until the kit's first release, use `@main` instead of `@v1`.

| Input | Default | Purpose |
|---|---|---|
| `working-directory` | `.` | The plugin's folder in the repository |
| `databases` | `["mysql:5.5", "mysql:latest", "mariadb:latest"]` | The Docker images to test on; set the whole list to add or drop one |
| `multisite` | `true` | `false` skips the multisite run |

- It runs `vendor/bin/phpunit` outside wp-env, with the plugin copied to `wp-content/plugins/<slug>`. The test bootstrap must find WordPress's test library through `WP_TESTS_DIR`.
- It doesn't read `.wp-env.json`, so tests that need another plugin or a constant set there fail.
- `TEST_DATABASE` holds the image name, for a test that depends on the database.
- A branch rule requires the `database / Result` check, since the other names change with `databases`.
