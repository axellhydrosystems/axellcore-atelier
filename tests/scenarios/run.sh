#!/bin/bash
# Runs the migration scenarios on a THROWAWAY Studio site that has the plugin
# and its pt_BR language pack installed (see migration-scenarios.php).
#   tests/scenarios/run.sh /path/to/sandbox-site
# The language groups take the pack out of wp-content/languages/plugins and
# put it back, each in its own process.
set -u
SITE="${1:?usage: run.sh <sandbox site path>}"
case "$SITE" in *sandbox*) ;; *) echo "refusing: the site path must contain 'sandbox'"; exit 2;; esac
HERE="$(cd "$(dirname "$0")" && pwd)"
LANGDIR="$SITE/wp-content/languages/plugins"
HOLD="$(mktemp -d)"
run() { (cd "$SITE" && studio wp --user=1 eval-file "$HERE/migration-scenarios.php" "$1" 2>&1 | grep "^RES:" | sed "s/^RES:/[$1] /"); }
pack_out() { mkdir -p "$HOLD" && mv "$LANGDIR"/axellcore-atelier-pt_BR* "$HOLD"/; }
pack_in()  { mv "$HOLD"/axellcore-atelier-pt_BR* "$LANGDIR"/; }

run core
pack_out; run missing; run wait; run missing; pack_in; run arrives
run english
run profile
