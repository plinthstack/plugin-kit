# Documentation

Each page covers one task in a plugin that uses the kit. Commands run from the plugin's folder.

| Task | Page |
|---|---|
| Write the shared files, and keep versions the same everywhere | [Generate files](generate-files.md) |
| Run every check before a push | [Run the static checks](static-checks.md) |
| Set up PHPCS and PHPStan | [Check PHP](php.md) |
| Set up Prettier, ESLint and Stylelint | [Check JavaScript and CSS](js-and-css.md) |
| Stop a commit that fails a check | [Check staged files before a commit](pre-commit.md) |
| Set up Playwright | [Run browser tests](browser-tests.md) |
| Check the version, build the zip and publish it | [Release a plugin](release.md) |
| Add templates and `plugin-kit.json` keys from another package | [Extend the kit from another package](extend.md) |

## GitHub workflows

A plugin's CI calls these from its own workflow.

| Workflow | Page |
|---|---|
| `static.yml` | [Run the static checks](static-checks.md#in-ci) |
| `tests.yml`, `database.yml` | [Run the tests in CI](tests.md) |
| `plugin-check.yml` | [Run Plugin Check in CI](plugin-check.md) |
| `release.yml` | [Release a plugin](release.md#publish-from-a-tag) |

To change the kit itself, see [Work on the kit](development.md).
