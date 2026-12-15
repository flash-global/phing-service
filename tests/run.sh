#!/usr/bin/env bash
#
# Smoke tests: run the shared targets against a throwaway copy of tests/fixture/app
# with the Phing version installed by Composer, and check the files they produce.
#
set -u

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
PHING="$ROOT/vendor/bin/phing"
WORK="$(mktemp -d)"
trap 'rm -rf "$WORK"' EXIT
FAILED=0

[ -x "$PHING" ] || { echo "vendor/bin/phing not found: run 'composer update' first" >&2; exit 2; }

ok()   { echo "  ok    $1"; }
fail() { echo "  FAIL  $1"; FAILED=1; }

check() { # check <label> <command...>
    local label="$1"; shift
    if "$@" >/dev/null 2>&1; then ok "$label"; else fail "$label"; fi
}

new_app() { # new_app <dir> : fresh fixture wired to this checkout like a Composer install
    rm -rf "$1"
    cp -R "$ROOT/tests/fixture/app" "$1"
    mkdir -p "$1/vendor/fei"
    ln -s "$ROOT" "$1/vendor/fei/phing-service"
    ln -s "$ROOT/vendor/bin" "$1/vendor/bin"
}

phing() { # phing <label> <dir> <args...> : target must end with BUILD FINISHED
    local label="$1" dir="$2"; shift 2
    if (cd "$dir" && "$PHING" "$@" </dev/null) >"$WORK/out.log" 2>&1 && grep -q 'BUILD FINISHED' "$WORK/out.log"; then
        ok "$label"
    else
        fail "$label"; sed 's/^/        /' "$WORK/out.log"
    fi
}

echo "PHP $(php -r 'echo PHP_VERSION;') / $("$PHING" -v | head -n 1)"

APP="$WORK/app"

echo "local-setup-system"
new_app "$APP"
phing "target runs" "$APP" -f phing.xml local-setup-system
check "tokens replaced in php config" grep -q "'host' => 'db_host'" "$APP/config/local/db.php"
check "settings_local.override.ini wins" grep -q "'user' => 'override_user'" "$APP/config/local/db.php"
check "boolean property kept as text" grep -q "'enabled' => true" "$APP/config/local/db.php"
check "dollar sign left untouched" grep -qF "'price' => '\$10'" "$APP/config/local/db.php"
check "tokens replaced in json config" grep -q '"host": "db_host"' "$APP/config/local/api.json"
check "tokens replaced in xml config" grep -q 'host="db_host"' "$APP/config/local/services.xml"
check "no .dist left in config/local" bash -c "! ls '$APP'/config/local/*.dist"
check "connect key written" diff "$APP/config/local/keys/connect.key" <(printf -- '-----BEGIN RSA PRIVATE KEY-----\nAAAA\nBBBB\nCCCC\n-----END RSA PRIVATE KEY-----')
phing "target can be run twice" "$APP" -f phing.xml local-setup-system

echo "setup-system"
new_app "$APP"
mkdir -p "$APP/config/local"
phing "target runs" "$APP" -f phing.xml setup-system
check "tokens replaced in php config" grep -q "'host' => 'db_host'" "$APP/config/local/db.php"

echo "setup-acceptance"
phing "target runs" "$APP" -f phing.xml setup-acceptance
check "suite file generated" diff "$APP/tests/api.suite.yml" <(printf "url: http://app_php\npublic: http://qa.app.local\ndsn: 'mysql:host=app_mysql;dbname=app'\nqueue: app_beanstalk\n")

echo "without-acceptance"
phing "target runs" "$APP" -f phing.xml without-acceptance
check "acceptance suite removed" test ! -e "$APP/tests/api.suite.yml"
check "unit suite kept" test -f "$APP/tests/unit.suite.yml"

echo "prepare-behat / prepare-dredd"
phing "targets run" "$APP" -f phing.xml prepare-behat prepare-dredd
check "behat.yml generated" grep -qx 'base_url: http://qa.app.local debug: false' "$APP/behat.yml"
check "dredd.yml generated" grep -qx 'endpoint: http://qa.app.local key: dummy-apiary-key' "$APP/dredd.yml"

echo "help"
phing "target runs" "$APP" -f phing.xml help
check "targets are listed" grep -q 'local-setup-system' "$WORK/out.log"

echo "clean-build"
phing "target runs" "$APP" -f phing.xml clean-build
check "listed paths removed" bash -c "! ls -d '$APP'/data '$APP'/tests '$APP'/codeception.yml '$APP'/grumphp.yml"
check "*.suite.yml.dist removed" test ! -e "$APP/src/extra.suite.yml.dist"
check "sources kept" test -f "$APP/src/keep.php"

echo "init-project"
INIT="$WORK/init"
mkdir -p "$INIT/app/config" "$INIT/tests" "$INIT/vendor/fei"
ln -s "$ROOT" "$INIT/vendor/fei/phing-service"
echo '<?php return [];' > "$INIT/app/config/db.php"
echo 'actor: ApiTester' > "$INIT/tests/api.suite.yml"
phing "target runs with default answers" "$INIT" -f vendor/fei/phing-service/initProject.xml "-Dproject.basedir=$INIT" init-project
check "phing.xml created" grep -q 'vendor/fei/phing-service/setup-system.xml' "$INIT/phing.xml"
check "settings_local.ini created" grep -qx 'qaPattern=project_php' "$INIT/settings_local.ini"
check "config renamed to .dist" test -f "$INIT/app/config/db.php.dist"
check "suite renamed to .dist" test -f "$INIT/tests/api.suite.yml.dist"

echo
if [ "$FAILED" -ne 0 ]; then echo "FAILED"; exit 1; fi
echo "All checks passed"
