# Release a plugin

## Check the version

`vendor/bin/plugin-kit version [tag]` prints the plugin's version. It exits 1 unless these agree, and name the tag when there is one, with or without a leading `v`:

1. The `Version` header in `<slug>.php`.
2. `define( '<PREFIX>_VERSION', '…' );` in the same file.
3. The `Stable tag` in `readme.txt`.

## Build the release zip

`vendor/bin/plugin-kit zip` writes `dist/<slug>.zip`. Run it from the plugin's folder after `composer install` and `npm run build`. The zip holds:

1. The committed files, without those `.gitattributes` marks `export-ignore`. It lists changes that aren't committed, since they are left out.
2. `build/`.
3. `vendor/` with the runtime Composer packages and an optimized autoloader, when `composer.json` has either. The plugin's own `vendor/` doesn't change.

- It needs git, Composer and PHP's zip extension.
- It stops, and writes no zip, when `build/` is empty, `composer.lock` has changes that aren't committed, or the plugin holds a submodule or a link to a folder.
- The plugin's Composer scripts don't run, and a runtime package can't come from a relative `path` repository.

## Publish from a tag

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

Until the kit's first release, use `@main` instead of `@v1`.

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
