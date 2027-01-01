# Work on the kit

## Tests

`composer test` runs, in order:

1. PHPCS (`phpcs.xml`) and PHPStan (`phpstan.neon.dist`) on the kit's own PHP.
2. `plugin-kit` with no arguments (usage message) and `plugin-kit validate` against `tests/fixtures/`.
3. PHPCS and PHPStan against the sample plugins in `tests/phpcs/` and `tests/phpstan/`.
4. A self-test of `tests/phpstan-ids.php` for errors PHPStan reports outside any file.
5. `plugin-kit sync` in a throwaway plugin that installs the kit and the sample package in `tests/sync/extension/` through Composer. It needs `jq`.
6. `plugin-kit zip` in a throwaway plugin with a runtime package, compared with the list of files it should pack. It needs `jq` and `unzip`.
7. `plugin-kit check` in a copy of the sample plugin, with stand-ins for Composer and npm, to check what it runs and how it reports a failure. It needs `jq`.

Run `vendor/bin/phpcs` or `vendor/bin/phpstan analyse --memory-limit=1G` to check the kit alone.

`npm test` runs, in order:

1. Prettier on the samples in `tests/prettier/`, with the kit's config and a plugin override, compared with each expected file.
2. ESLint on the samples in `tests/eslint/`, with the kit's config and a plugin override, compared with each expected list of rule IDs, then on a plugin-shaped folder to check it skips `build/` and `vendor/`.
3. Stylelint on the samples in `tests/stylelint/` the same way, then on Prettier-formatted stylesheets to check its fixes leave Prettier nothing to change.
4. Lint-staged in a throwaway git repo, staging the PHPCS, ESLint, stylelint and Prettier samples to check which commits it blocks. It needs `composer install` first.
5. The Playwright config, with each variable that changes its address, that it finds tests in a plugin's own `testDir`, and that it starts wp-env only when the site is down. No browser runs.
6. The static workflow's `plugin-kit.json` step and `plugin-kit version`, on copies of `tests/plugin` with versions changed or lines removed, then that the workflow runs the plugin's `check` script and every zizmor suppression gives a reason.
7. The tests workflow's matrix step, with fixed versions and each input.
8. The release workflow's wordpress.org step, against a local Subversion repository. It needs `svn`, `svnadmin`, `rsync` and `zip`.
9. Every Markdown file's relative links, heading anchors and `path:line` references, and that the input tables in these pages match the workflows, then the same check on a repo with one of each problem.

Suites 6 to 9 need the Go `yq` (mikefarah/yq) v4, not the Python one. All nine suites run even when one fails.

`tests/gate.sh` runs every CI check except Plugin Check, the release dry run and the WordPress and database test matrices, with the commands read from the workflow files. The sample plugin runs in a clean copy, as in CI. The script needs Composer, Docker, `gh` and `yq`, and switches to a supported Node version when nvm has one. PHP checks use the local PHP version, and it prints a note when that differs from CI's.

## CI

CI runs on every pull request and each push to `main`. `weekly.yml` also runs it on `main` every Monday at 04:00 UTC, so a new advisory shows up without a push. GitHub turns a scheduled workflow off after 60 days without repository activity; `gh workflow enable weekly.yml` turns it back on.

| Job | Checks |
|---|---|
| `php` | `composer validate --strict`, then `composer test` |
| `npm` | `composer install` (for the pre-commit test's PHPCS), `npm ci`, `npm test`, then the npm tarball holds exactly the paths in the job's expected list |
| `static` | `static.yml` on the sample plugin in `tests/plugin` |
| `tests` | `tests.yml` on the sample plugin, with the default rows, browser tests included |
| `database` | `database.yml` on the sample plugin, with the default databases |
| `plugin-check` | `plugin-check.yml` on the sample plugin, without the rule that `Tested up to` names the latest WordPress |
| `release` | `release.yml` on the sample plugin as a dry run, without wordpress.org |
| `actionlint` | `.github/workflows/`; run it locally with `docker run --rm -v "$PWD":/repo -w /repo rhysd/actionlint:1.7.12` |
| `zizmor` | Security of `.github/`, including pinned actions with known vulnerabilities; run it locally with `GH_TOKEN="$(gh auth token)" docker run --rm -v "$PWD":/repo -w /repo -e GH_TOKEN ghcr.io/zizmorcore/zizmor:1.34.0 --strict-collection .github`. Suppress a finding with `# zizmor: ignore[<audit>] <reason>` on its line |

A new shared config goes in `package.json` `files` and `exports`, and, with every file path it packs, in the `npm` job's expected list.

`tests/plugin` installs a copy of the kit (`install-links=true`), so its `package-lock.json` keeps the kit's dependency versions from when it was last written. When the kit's npm dependencies change, delete `tests/plugin/package-lock.json` and `tests/plugin/node_modules`, then run `npm install` there; a plain `npm install` keeps the old lock. When the `static` job's npm audit fails, run `npm audit fix` there.

## Dependencies

- Dependabot checks the Composer, npm and GitHub Actions dependencies weekly, for releases at least 7 days old. Each ecosystem gets one PR for its minor and patch updates, and one PR per major update. Composer and npm security updates skip the wait.
- Every action is pinned to a commit SHA with its release in a comment, and Dependabot updates both. The comment uses the release's exact name, such as `v7.0.1` or `2.41.0`. GitHub sends no security alerts for actions pinned this way; the `zizmor` job fails on a vulnerable one instead, and the fix is to change the pin.
- The actionlint and zizmor images are pinned by tag and digest in `ci.yml` and bumped by hand, since Dependabot skips `docker://` references.
- Dependabot skips major versions of ESLint, stylelint and stylelint-scss (see [ESLint](js-and-css.md#eslint) and [Stylelint](js-and-css.md#stylelint)) and of PHPUnit, which the WordPress test library needs at 9.
