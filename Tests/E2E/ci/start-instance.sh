#!/usr/bin/env bash
# Starts the instance built by setup-instance.sh on 127.0.0.1:8093 (background) and prepares the demo content.
#   ci/start-instance.sh <instance dir> [extra env assignments for the server, e.g. VO_E2E_API_BASE=...]
set -euo pipefail
instance="$1"
router="$(cd "$(dirname "$0")" && pwd)/router.php"
cd "$instance"
# Development/E2E: the only context (besides Testing) in which VO_E2E_API_BASE is honoured.
export TYPO3_CONTEXT="${TYPO3_CONTEXT:-Development/E2E}"
vendor/bin/typo3 extension:setup --no-interaction
vendor/bin/typo3 videooptimizer:demo --update-video
vendor/bin/typo3 cache:flush
(cd public && PHP_CLI_SERVER_WORKERS=4 nohup php -S 127.0.0.1:8093 "$router" >/tmp/typo3-server.log 2>&1 &)
