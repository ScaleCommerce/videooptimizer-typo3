#!/usr/bin/env bash
# Builds a throw-away TYPO3 14 instance (SQLite) with this extension for the E2E run, e.g. in GitHub Actions.
#   ci/setup-instance.sh <instance dir> <extension dir>
# TYPO3_VERSION=14.3.0 pins TYPO3 to that release, e.g. the minimum supported one (default: the current 14.3).
# Afterwards start it with ci/start-instance.sh. Needs PHP 8.4+, composer.
set -euo pipefail
instance="$1"
extension="$(cd "$2" && pwd)"
password="${E2E_BE_PASSWORD:-E2e-Pass-2026!x}"

composer create-project typo3/cms-base-distribution:^14.3 "$instance" --no-interaction --no-progress --no-install
cd "$instance"
composer config repositories.videooptimizer "{\"type\": \"path\", \"url\": \"$extension\", \"options\": {\"symlink\": true}}"
# The base distribution pins platform.php to its minimum PHP; the extension needs 8.4.
composer config --unset platform.php
if [ -n "${TYPO3_VERSION:-}" ]; then
    # Composer refuses TYPO3 releases with security advisories; allowed for this local throw-away instance only.
    composer config policy.advisories.block false
    composer require "typo3/cms-core:$TYPO3_VERSION" scalecommerce/videooptimizer-typo3:@dev --no-interaction --no-progress -W
else
    composer require scalecommerce/videooptimizer-typo3:@dev --no-interaction --no-progress -W
fi

TYPO3_CONTEXT=Development vendor/bin/typo3 setup --no-interaction --force \
    --driver=sqlite --admin-username=admin --admin-user-password="$password" --admin-email=admin@example.com \
    --project-name="E2E" --create-site="http://127.0.0.1:8093/" --server-type=other

# The demo site set places one element of every kind on the root page.
if grep -q '^dependencies:' config/sites/main/config.yaml; then
    sed -i.bak 's#^dependencies:.*#&\n  - scalecommerce/videooptimizer-demo#' config/sites/main/config.yaml && rm -f config/sites/main/config.yaml.bak
else
    printf 'dependencies:\n  - scalecommerce/videooptimizer-demo\n' >> config/sites/main/config.yaml
fi
# German backend labels (extension translations) without a language pack.
cat > config/system/additional.php <<'PHP'
<?php
$GLOBALS['TYPO3_CONF_VARS']['LANG']['availableLocales'] = ['de'];
PHP
