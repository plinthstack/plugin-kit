#!/usr/bin/env bash
# Runs plugin-kit zip in a throwaway plugin with a runtime package and the kit as a dev dependency, and lists what it packs.
set -u
# shellcheck source=tests/lib.sh
. "$(dirname "$0")/lib.sh"
root=$PWD
plugin=$(temp_dir) && library=$(temp_dir) && TMPDIR=$(temp_dir) || exit 1
export TMPDIR
trap 'rm -rf "$plugin" "$library" "$TMPDIR"' EXIT
cp -R tests/plugin/. "$plugin"
cd "$plugin" || exit 1
rm -rf vendor node_modules build dist composer.lock

echo '{ "name": "plinthstack/demo-library", "version": "1.0.0", "autoload": { "files": [ "library.php" ] } }' >"$library/composer.json"
echo '<?php' >"$library/library.php"
mkdir inc && echo '<?php' >inc/class-demo.php
jq --arg kit "$root" --arg library "$library" '.repositories = [ { type: "path", url: $kit }, { type: "path", url: $library } ]
	| .require["plinthstack/demo-library"] = "@dev" | .autoload.classmap = [ "inc/" ]' composer.json >edited && mv edited composer.json
if ! log=$(composer install --no-interaction --no-progress --no-plugins 2>&1); then
	echo "$log"
	report "zip installs the plugin's packages" 1
	finish
fi
git init -q . && git config user.name demo && git config user.email demo@example.test && git config commit.gpgsign false
git add . && git commit -qm demo

# Runs plugin-kit zip and compares its exit code and whole output.
expect() {
	local status=$1 expected=$2 out got
	out=$(vendor/bin/plugin-kit zip 2>&1)
	got=$?
	[ "$got" -eq "$status" ] && [ "$out" = "$expected" ] || { echo "exit $got: $out"; return 1; }
}

expect 1 'build/ is missing or empty; run npm run build first' && [ ! -e dist ]
report "zip stops when the assets aren't built" $?
mkdir build
expect 1 'build/ is missing or empty; run npm run build first'
report "zip stops on an empty build" $?
echo 'built' >build/index.js
expect 0 'Wrote dist/plinthstack-demo.zip'
report "zip writes dist/<slug>.zip" $?
diff - <(unzip -Z1 dist/plinthstack-demo.zip | grep -v '/vendor/composer/') <<'FILES'
plinthstack-demo/build/index.js
plinthstack-demo/composer.json
plinthstack-demo/inc/class-demo.php
plinthstack-demo/plinthstack-demo.php
plinthstack-demo/readme.txt
plinthstack-demo/uninstall.php
plinthstack-demo/vendor/autoload.php
plinthstack-demo/vendor/plinthstack/demo-library/composer.json
plinthstack-demo/vendor/plinthstack/demo-library/library.php
FILES
report "zip holds only the plugin's code, its build and its runtime packages" $?
mkdir out && unzip -q dist/plinthstack-demo.zip -d out && php -r 'require "out/plinthstack-demo/vendor/autoload.php"; exit( class_exists( "Composer\InstalledVersions" ) && ! Composer\InstalledVersions::isInstalled( "plinthstack/plugin-kit" ) ? 0 : 1 );' && rm -rf out
report "zip's autoloader loads without the kit" $?
[ -x vendor/bin/plugin-kit ] && [ -z "$(ls -A "$TMPDIR")" ] && [ -z "$(git status --porcelain)" ]
report "zip leaves the plugin's own vendor/ alone and no temporary files" $?

echo 'new' >build/index.js && rm build/index.js && echo 'x' >build/other.js
expect 0 'Wrote dist/plinthstack-demo.zip' && ! unzip -Z1 dist/plinthstack-demo.zip | grep -q 'build/index.js'
report "zip drops files the last one had" $?
echo '<?php' >inc/class-new.php
expect 0 $'Wrote dist/plinthstack-demo.zip\nThese changes aren\'t committed, so they aren\'t in it:\n?? inc/class-new.php' && ! unzip -Z1 dist/plinthstack-demo.zip | grep -q class-new
report "zip names files that aren't committed" $?
rm inc/class-new.php

echo 'old' >build/index.php && git add -f build/index.php && git commit -qm 'Commit a built file' && mkdir build/blocks && echo 'x' >build/blocks/a.js
expect 0 'Wrote dist/plinthstack-demo.zip' && [ "$(unzip -Z1 dist/plinthstack-demo.zip | grep -c '/build/')" -eq 3 ]
report "zip packs a build that is partly committed" $?
git rm -q --cached build/index.php && git commit -qm 'Untrack it' && rm -r build/index.php build/blocks

jq '.description = "Draft"' composer.json >edited && mv edited composer.json
expect 0 $'Wrote dist/plinthstack-demo.zip\nThese changes aren\'t committed, so they aren\'t in it:\n M composer.json' && ! unzip -p dist/plinthstack-demo.zip plinthstack-demo/composer.json | grep -q Draft
report "zip packs composer.json as committed" $?
git restore composer.json
echo 'auth.json' >>.git/info/exclude && echo 'broken' >auth.json
out=$(vendor/bin/plugin-kit zip 2>&1)
[ $? -eq 1 ] && grep -q 'COMPOSER_AUTH' <<<"$out" && rm auth.json
report "zip passes the plugin's auth.json to Composer" $?

echo ' ' >>composer.lock
expect 1 "composer.lock has changes that aren't committed; commit it first"
report "zip stops on a lock file that isn't committed" $?
git restore composer.lock

mkdir build/real && ln -s real build/linked
expect 1 "build/linked: is a link to a folder or to nothing, which can't be packed"
report "zip stops on a linked folder in the build" $?
rm -r build/linked build/real && ln -s ../tests inc/linked && git add inc && git commit -qm 'Link a folder'
expect 1 "plinthstack-demo/inc/linked: is a link to a folder or to nothing, which can't be packed"
report "zip stops on a committed link to a folder" $?
git rm -q inc/linked && git commit -qm 'Unlink it'
echo 'x' >build/locked.js && chmod 000 build/locked.js
if [ "$(id -u)" -ne 0 ]; then
	out=$(vendor/bin/plugin-kit zip 2>&1)
	[ $? -eq 1 ] && grep -q '^build/locked.js: could not be packed$' <<<"$out"
	report "zip stops on a file it can't read" $?
fi
chmod 600 build/locked.js && rm build/locked.js
git -c protocol.file.allow=always submodule --quiet add "$plugin/.git" inc/sub && git commit -qm 'Add a submodule'
expect 1 "inc/sub: is a git submodule, which can't be packed; install it with Composer or mark it export-ignore"
report "zip stops on a submodule" $?
git rm -qf inc/sub .gitmodules && git commit -qm 'Remove it' && rm -rf .git/modules

jq '.scripts = { "post-install-cmd": "touch made.txt && vendor/bin/phpcs --version" }' composer.json >edited && mv edited composer.json
sed -i.bak 's#^/build.js export-ignore$#&\
/composer.json export-ignore#' .gitattributes && rm .gitattributes.bak && git commit -qam 'Keep composer.json out'
expect 0 'Wrote dist/plinthstack-demo.zip' && unzip -Z1 dist/plinthstack-demo.zip | grep -q demo-library/library.php && ! unzip -Z1 dist/plinthstack-demo.zip | grep -qE '^plinthstack-demo/(composer.json|made.txt)$'
report "zip packs vendor/ when composer.json stays out, and runs no Composer scripts" $?
git revert --no-edit HEAD >/dev/null

git init -q "$library" && git -C "$library" add . && git -C "$library" -c user.name=demo -c user.email=demo@example.test -c commit.gpgsign=false commit -qm demo && git -C "$library" branch -q -M main
jq --arg library "$library" '.repositories[1] = { type: "git", url: $library } | .require["plinthstack/demo-library"] = "dev-main"' composer.json >edited && mv edited composer.json
composer update --no-install --no-interaction --no-plugins --quiet plinthstack/demo-library && git commit -qam 'Use a git package'
expect 0 'Wrote dist/plinthstack-demo.zip' && unzip -Z1 dist/plinthstack-demo.zip | grep -q demo-library/library.php && ! unzip -Z1 dist/plinthstack-demo.zip | grep -q '\.git/'
report "zip leaves out a cloned package's git history" $?
git revert --no-edit HEAD >/dev/null

git rm -q --cached composer.lock && git commit -qm 'Untrack the lock'
expect 1 "composer.lock has changes that aren't committed; commit it first"
report "zip stops on a lock file git doesn't know" $?
echo 'composer.lock' >>.git/info/exclude && mv composer.lock kept.lock
expect 1 'composer.lock is missing; run composer install first' && [ -z "$(ls -A "$TMPDIR")" ]
report "zip stops without a lock file, and cleans up" $?
echo 'x' >composer.lock
out=$(vendor/bin/plugin-kit zip 2>&1)
[ $? -eq 1 ] && grep -q '^composer install failed:' <<<"$out"
report "zip reports a failed Composer install" $?
mv kept.lock composer.lock

jq '.require["plinthstack/plugin-kit"] = "@dev" | del(.["require-dev"])' composer.json >edited && mv edited composer.json && git commit -qam 'Require the kit'
expect 1 'composer.json: move plinthstack/plugin-kit to require-dev, or it ships with the plugin'
report "zip refuses to ship the kit" $?
jq 'del(.require["plinthstack/plugin-kit"], .require["plinthstack/demo-library"], .autoload)' composer.json >edited && mv edited composer.json && git commit -qam 'Require nothing'
expect 0 'Wrote dist/plinthstack-demo.zip' && ! unzip -Z1 dist/plinthstack-demo.zip | grep -q vendor
report "zip leaves out vendor/ when the plugin needs no packages" $?

finish
