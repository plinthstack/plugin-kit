#!/usr/bin/env bash
# Runs static.yml's plugin-kit.json step and plugin-kit version on copies of tests/plugin with one file changed, and checks which pass.
# Also checks that no failing check can hide a later one.
set -u
# shellcheck source=tests/lib.sh
. "$(dirname "$0")/lib.sh"

root=$PWD

# Prints the run script of the static.yml step with the given id or name; fails when there is none.
step() {
	yq -e ".jobs.static.steps[] | select(.id == \"$1\" or .name == \"$1\") | .run" .github/workflows/static.yml
}
if ! read_kit=$(step kit) || ! step 'Check versions agree' | grep -qx 'composer exec plugin-kit -- version'; then
	echo 'FAIL static.yml steps not found'
	exit 1
fi

# Copies the files the steps read from the sample plugin, applies each file and sed edit pair (- deletes the file), and runs both steps in the copy.
# Exits 1 when a step fails, and 2 when an edit fails or changes nothing, so a broken case never passes as a failing step.
versions() {
	local dir status
	dir=$(temp_dir) || return 1
	(
		cp tests/plugin/{plugin-kit.json,plinthstack-demo.php,readme.txt} "$dir" && cd "$dir" || exit 2
		while [ $# -gt 0 ]; do
			if [ "$2" = - ]; then
				rm "$1" || exit 2
			else
				sed -i.bak "$2" "$1" && ! cmp -s "$1" "$1.bak" || exit 2
			fi
			shift 2
		done
		# GitHub runs each step with bash -eo pipefail.
		export GITHUB_OUTPUT=$dir/output
		bash -eo pipefail -c "$read_kit" 2>&1 || exit 1
		"$root/bin/plugin-kit" version ${tag:+"$tag"} 2>&1 || exit 1
	)
	status=$?
	rm -rf "$dir"
	return $status
}

# Passes when versions exits 1, so a step failed rather than the edit, and its output holds the pattern in $expect when set.
fails() {
	local out status
	out=$(versions "$@")
	status=$?
	[ $status -eq 1 ] && grep -q -- "${expect:-}" <<<"$out"
}

versions >/dev/null
report "static versions agree in tests/plugin" $?
versions readme.txt 's/^Stable tag: 1.0.0$/Stable tag: 1.0.0  /' >/dev/null
report "static versions ignore trailing space" $?
versions plugin-kit.json $'s/$/\r/' plinthstack-demo.php $'s/$/\r/' readme.txt $'s/$/\r/' >/dev/null
report "static versions ignore CRLF line endings" $?
versions plinthstack-demo.php "s#^define( 'PLINTHSTACK_DEMO_VERSION', '1.0.0' );\$#\tdefine( 'PLINTHSTACK_DEMO_VERSION', '1.0.0' ); // Version.#" >/dev/null
report "static versions read an indented define with a comment" $?
versions plinthstack-demo.php $'s#^define( \'PLINTHSTACK_DEMO_VERSION\', \'1.0.0\' );$#&\\\n * Version: 9.9.9#' >/dev/null
report "static versions read only the first Version header" $?
fails plinthstack-demo.php 's/Version:     1.0.0/Version:     1.0.1/'
report "static versions fail on a different header" $?
fails plinthstack-demo.php "s/'1.0.0' );/'1.0.1' );/"
report "static versions fail on a different constant" $?
fails readme.txt 's/^Stable tag: 1.0.0$/Stable tag: 1.0.1/'
report "static versions fail on a different stable tag" $?
fails plugin-kit.json 's/"prefix": "plinthstack_demo"/"prefix": "plinthstack_other"/'
report "static versions fail when the constant is not the prefix's" $?
fails plinthstack-demo.php '/1\.0\.0/d' readme.txt '/^Stable tag/d'
report "static versions fail when no line is found" $?
expect="readme.txt not found" fails readme.txt -
report "static versions fail without readme.txt" $?
tag=1.0.0 versions >/dev/null && tag=v1.0.0 versions >/dev/null
report "static versions accept a tag with or without a v" $?
expect="The tag v1.0.1 doesn't name version 1.0.0" tag=v1.0.1 fails
report "static versions fail on another tag" $?
fails plugin-kit.json '/"prefix"/d'
report "static fails on plugin-kit.json without a prefix" $?
fails plugin-kit.json '/"requires_php"/d'
report "static fails on plugin-kit.json without requires_php" $?

# Passes when its argument is empty.
empty() {
	[ -z "$1" ]
}

# Prints each check whose condition does not hold both the cancelled guard and its own install step.
unguarded() {
	yq '.jobs.static.steps[] | select(.run and .id != "kit") | [.name // .run, (.run | test("^composer ") | tostring), (.run | test("^npm (run|audit)") | tostring), .if // ""] | @tsv' .github/workflows/static.yml |
		awk -F '\t' '{ want = $2 == "true" ? "steps.composer.outcome" : $3 == "true" ? "steps.npm.outcome" : "steps." }
			!index( $4, "!cancelled()" ) || !index( $4, want ) { print $1 } END { if ( NR < 10 ) print "too few steps read" }'
}
empty "$(unguarded)"
report "static runs every check after one fails" $?

# Prints each zizmor suppression in the workflows that gives no reason.
unexplained() {
	grep -rnE 'zizmor: *ignore\[[^]]*\][[:space:]]*$' .github
}
empty "$(unexplained)"
report "workflows give a reason for every zizmor suppression" $?

finish
