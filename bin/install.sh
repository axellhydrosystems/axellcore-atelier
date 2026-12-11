#!/usr/bin/env bash
# After cloning: makes what the repository does not hold, so the plugin runs and the checks pass.
#
#   bin/install.sh                          composer packages, then the third-party libraries
#   WP="studio wp" bin/install.sh           WP-CLI is $WP ("wp" by default)
#   AXELLCORE_ATELIER_NO_DEV=1 bin/install.sh  only what ships (the release does this)
#
# What it makes:
#   vendor/                  Composer's packages: development tools and the libraries' sources (never shipped)
#   includes/third-party/    dompdf and what it needs, under Axellcore_Atelier\Vendor (bin/deps.php)
#
# build/ is committed: no npm step is needed to run the plugin.
set -euo pipefail
cd "$(dirname "$0")/.."

composer_flags=(--no-interaction --prefer-dist)
[ -n "${AXELLCORE_ATELIER_NO_DEV:-}" ] && composer_flags+=(--no-dev)
composer install "${composer_flags[@]}"

read -r -a wp <<< "${WP:-wp}"
"${wp[@]}" --require=bin/deps.php axc deps
