#!/usr/bin/env bash
# Builds a throw-away TYPO3 14 instance (SQLite) with this extension for the E2E run, e.g. in GitHub Actions.
#   ci/setup-instance.sh <instance dir> <extension dir>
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
composer require scalecommerce/videooptimizer-typo3:@dev --no-interaction --no-progress -W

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
