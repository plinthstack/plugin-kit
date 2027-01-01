# plugin-kit

Shared tooling and scaffold for PlinthStack WordPress plugins, shipped as a Composer package and an npm package from this repo. The design and the options ruled out are in [#1](https://github.com/plinthstack/plugin-kit/issues/1), whose sub-issue order is the priority order. How a plugin uses each part is in [docs/](docs/README.md), one page per task.

## File map

| Path | Holds |
|---|---|
| `docs/` | The docs: an index, one page per task, and `development.md` for the kit itself |
| `bin/plugin-kit`, `src/` | The PHP command and its classes |
| `schema/` | The JSON Schema for a plugin's `plugin-kit.json` |
| `templates/` | Templates for the files `plugin-kit sync` generates, listed in `composer.json` under `extra.plugin-kit` |
| `phpcs/`, `phpstan/` | The shared PHP configs that plugins include |
| `eslint.config.js`, `lint-staged.config.js`, `playwright.config.js` (with `playwright.global-setup.js`), `prettier.config.js`, `stylelint.config.js` | The shared npm configs that plugins extend |
| `phpcs.xml`, `phpstan.neon.dist` | The kit's checks on its own PHP |
| `.github/workflows/static.yml`, `.github/workflows/tests.yml`, `.github/workflows/database.yml`, `.github/workflows/plugin-check.yml`, `.github/workflows/release.yml` | Reusable workflows that plugins call |
| `.github/workflows/ci.yml`, `.github/workflows/weekly.yml` | The kit's own CI, and its Monday run |
| `tests/plugin/` | The sample plugin CI runs the reusable workflows on |
| `tests/*.sh`, `tests/docs.mjs` | The test suites; each `tests/<name>/` folder holds a suite's samples |

## Commands

| Command | Runs |
|---|---|
| `tests/gate.sh` | Every CI check except Plugin Check, the release dry run and the WordPress and database test matrices |
| `composer test` | The PHP checks and tests |
| `npm test` | The npm, workflow and docs tests |
| `tests/<name>.sh` | One suite |

## Traps

- After an npm dependency change, delete `tests/plugin/package-lock.json` and `tests/plugin/node_modules`, then run `npm install` there. A plain install keeps the old versions.
- When a major update of a package and its peer, such as `@wordpress/stylelint-config` and stylelint, stops with `ERESOLVE`, run `npm uninstall` on both, restore `package.json`, then `npm install`. npm otherwise holds on to the locked versions.
- `npm run` in `tests/plugin` can find a command in the kit's own `node_modules`, which hides a missing dependency. CI doesn't have that fallback.
- The `ws` override belongs under `@wordpress/env`. At the top level it also changes the major version other packages get.
- A new shared npm config also goes in `package.json` `files` and `exports`, and in the `npm` job's expected list in `ci.yml`.
- actionlint and zizmor disagree on `uses: ./…`; keep `./` and the inline suppression until actionlint accepts `$/`.

## Rules

- Samples, docs and demos use the `plinthstack-demo` plugin: namespace `PlinthStack\Demo`, prefix `plinthstack_demo`.
- The kit ships no runtime code. Code that runs in a plugin is generated into it with the plugin's own prefix.
- Never name a private repository or an unreleased plugin in code, docs, issues, PRs or commits. This repo is public.
- Never weaken a check to make it pass. A suppression carries its reason on the same line.

## GitHub settings

These aren't in any file, so update this table in the same session as a change.

| Setting | Value |
|---|---|
| Merging | Squash only; the PR title is the commit, with no body; the branch is deleted |
| "Protect main" ruleset | Signed commits, one approval, resolved threads, no force push or deletion; admins can bypass it on a pull request |
| Required checks | `php`, `npm`, `static / Lint, analyse and build`, `tests / Result`, `database / Result`, `plugin-check / Plugin Check`, `actionlint`, `zizmor` |
| Actions token | Read-only |
| Security | Dependabot alerts and updates, secret scanning, push protection and private vulnerability reporting are on |
| Wiki | Off |
