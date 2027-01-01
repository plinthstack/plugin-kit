# Run Plugin Check in CI

This workflow builds the release zip with [`plugin-kit zip`](release.md#build-the-release-zip) and runs [Plugin Check](https://wordpress.org/plugins/plugin-check/), which wordpress.org runs on submissions, on its content. An error fails the job; a warning only shows on the run:

```yaml
jobs:
  plugin-check:
    uses: plinthstack/plugin-kit/.github/workflows/plugin-check.yml@v1
```

Until the kit's first release, use `@main` instead of `@v1`.

| Input | Default | Purpose |
|---|---|---|
| `working-directory` | `.` | The plugin's folder in the repository |
| `js` | `true` | `false` skips `npm ci` and `npm run build` |
| `node-version` | the plugin's `.nvmrc` | Node version for the job |
| `ignore-codes` | none | Plugin Check codes to ignore, separated by commas |

- It runs the latest Plugin Check on the latest WordPress, so a new release of either can add errors. After a WordPress release, it fails until `tested_up_to` in `plugin-kit.json` is raised and `plugin-kit sync` is run.
- A branch rule requires the `plugin-check / Plugin Check` check.
