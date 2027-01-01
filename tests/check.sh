#!/usr/bin/env bash
# Runs plugin-kit check in a copy of the sample plugin, with stand-ins for Composer and npm that record their arguments.
set -u
# shellcheck source=tests/lib.sh
. "$(dirname "$0")/lib.sh"
dir=$(temp_dir) || exit 1
trap 'rm -rf "$dir"' EXIT
# The kit is installed as in a plugin: a copy without its own vendor/.
mkdir "$dir/bin" "$dir/kit" && cp -R bin src schema templates phpcs phpstan composer.json "$dir/kit" && cp -R tests/plugin "$dir/plugin" && rm -rf "$dir/plugin/"{node_modules,vendor,composer.lock} && cd "$dir/plugin" || exit 1
jq '.repositories = [ { type: "path", url: "../kit", options: { symlink: false } } ]' composer.json >composer.new && mv composer.new composer.json
if ! log=$(composer install --no-interaction --no-progress 2>&1); then
	echo "$log"
	report "check installs the kit" 1
	finish
fi

# Each stand-in fails when its arguments match $FAILS.
for tool in composer npm; do
	cat >"$dir/bin/$tool" <<-'SH'
		#!/usr/bin/env bash
		echo "$(basename "$0") ran" >&2
		echo "$(basename "$0") $* timeout=$COMPOSER_PROCESS_TIMEOUT" >>"$CALLS"
		[[ -z "$FAILS" || "$*" != *$FAILS* ]]
	SH
	chmod +x "$dir/bin/$tool"
done

# Runs the command with the given arguments; its output goes to $out, its exit code to $code and the calls it made to $calls.
run() {
	: >"$dir/calls"
	out=$(env -u COMPOSER_BINARY -u GITHUB_ACTIONS PATH="$dir/bin:$PATH" CALLS="$dir/calls" FAILS="${fails:-}" ${github:+GITHUB_ACTIONS=true} vendor/bin/plugin-kit check "$@" 2>"$dir/errors")
	code=$?
	calls=$(sed 's/ timeout=0$//' "$dir/calls")
}
php_calls=$'composer run-script lint\ncomposer run-script analyze\ncomposer audit'
npm_calls=$'npm run lint:js\nnpm run lint:css\nnpm run test:js\nnpm run build\nnpm audit --audit-level=high'

run
[ $code -eq 0 ] && [ "$calls" = "$php_calls"$'\n'"$npm_calls" ] && [ "$(grep -c '^ok   ' <<<"$out")" -eq 11 ]
report "check runs every check in order, without Composer's time limit" $?

fails=lint run
[ $code -eq 1 ] && [ "$calls" = "$php_calls"$'\n'"$npm_calls" ] && [ "$(grep '^FAIL ' <<<"$out")" = $'FAIL PHP lint\nFAIL JavaScript lint\nFAIL Style lint' ]
report "check runs the later checks after one fails, and exits 1" $?

run --no-js
[ $code -eq 0 ] && [ "$calls" = "$php_calls" ]
report "check --no-js skips the npm checks" $?

github=1 fails=audit run
grep -qx '::group::PHP lint' <<<"$out" && [ "$(grep '^::error::' <<<"$out")" = $'::error::Composer security audit failed\n::error::npm security audit failed' ]
report "check groups its output and marks failures on GitHub" $?

jq 'del(.scripts["test:js"])' package.json >package.new && mv package.new package.json && run
[ $code -eq 0 ] && ! grep -q 'test:js' <<<"$calls" && grep -q 'npm run build' <<<"$calls"
report "check runs JavaScript tests only when the plugin has some" $?

echo '{ "scripts": {,' >package.json && run
[ $code -eq 0 ] && [ "$calls" = "$php_calls"$'\n'"$(grep -v test:js <<<"$npm_calls")" ]
report "check leaves a broken package.json to npm, and still runs the PHP checks" $?

rm package.json && run
[ $code -eq 0 ] && [ "$calls" = "$php_calls" ]
report "check skips the npm checks without a package.json" $?

sed -i.bak 's/Stable tag: 1.0.0/Stable tag: 2.0.0/' readme.txt && echo 9.9 >.php-version && sed -i.bak 's/"slug"/"slog"/' plugin-kit.json && run
[ $code -eq 1 ] && [ "$(grep '^FAIL ' <<<"$out")" = $'FAIL plugin-kit.json\nFAIL Generated files\nFAIL Versions' ] && [ "$calls" = "$php_calls" ]
report "check fails on an invalid plugin-kit.json" $?
mv plugin-kit.json.bak plugin-kit.json && run
[ $code -eq 1 ] && [ "$(grep '^FAIL ' <<<"$out")" = $'FAIL Generated files\nFAIL Versions' ]
report "check fails on an outdated file and a different version" $?
grep -A1 '^== Versions' <<<"$out" | grep -q '^Version mismatch: ' && grep -A1 '^== PHP lint' <<<"$out" | grep -qx 'composer ran' && [ ! -s "$dir/errors" ]
report "check prints each message under its own check, in one stream" $?

finish
