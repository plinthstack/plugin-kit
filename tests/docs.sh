#!/usr/bin/env bash
# Checks the repo's Markdown with tests/docs.mjs, then that it reports each kind of problem in a throwaway repo.
set -u
# shellcheck source=tests/lib.sh
. "$(dirname "$0")/lib.sh"

node tests/docs.mjs
report "docs links, references and input tables" $?

script=$PWD/tests/docs.mjs
dir=$(temp_dir) || exit 1
trap 'rm -rf "$dir"' EXIT
mkdir -p "$dir/.github/workflows"
cat >"$dir/.github/workflows/demo.yml" <<'YAML'
on:
  workflow_call:
    inputs:
      kept: { type: string, default: . }
      worded: { type: string, default: '' }
      changed: { type: boolean, default: true }
      missing: { type: string, default: x }
YAML
cp "$dir/.github/workflows/demo.yml" "$dir/.github/workflows/undocumented.yml"
echo 'on: [push]' >"$dir/.github/workflows/list.yml"
printf 'one\ntwo\n' >"$dir/two.md"
cat >"$dir/README.md" <<'MD'
# Demo
## Same name
## Same name
[ok](#same-name-1) [ok](README.md#demo) [ok](.github/workflows) [ok](https://example.com/#x) `[not a link](nowhere.md)` `two.md:2` `127.0.0.1:8888`

````md
```
[sample](nowhere.md)
```
````

- Item

	```
	[sample](nowhere.md)
	```

[bad](missing.md) [bad](#no-heading) `two.md:3`
## Workflow
```yaml
# A comment, not a heading
uses: plinthstack/plugin-kit/.github/workflows/demo.yml@v1
```

```bash
# install
```

| Input | Default | Purpose |
|---|---|---|
| `kept` | `.` | Kept |
| `worded` | in words | Worded |
| `changed` | `false` | Changed |
| `removed` | `x` | Removed |
MD
# shellcheck disable=SC2016 # The backticks are literal Markdown.
expected='README.md: missing.md is not a tracked file
README.md: #no-heading has no such heading
README.md: two.md:3 does not exist
README.md: .github/workflows/demo.yml input changed defaults to true, not `false`
README.md: .github/workflows/demo.yml input missing has no row
README.md: .github/workflows/demo.yml has no input removed
.github/workflows/undocumented.yml has inputs but no input table'
actual=$(cd "$dir" && git init -q && git add . && node "$script")
diff <(echo "$expected") <(echo "$actual")
report "docs problems are all reported" $?

finish
