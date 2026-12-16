#!/usr/bin/env bash
set -Eeuo pipefail
cd "$(dirname "$0")/.."
fixtures="${RUNNER_TEMP:?This script needs an isolated test runner}/homevlad-interface"
mkdir -p "$fixtures" "$fixtures/sessions" backups/updates
if [[ -e includes/config.php ]]; then
    echo 'The test stand needs a fresh checkout without an application configuration.' >&2
    exit 1
fi
trap 'if [[ -n "${server:-}" ]]; then kill "$server" 2>/dev/null || true; fi; rm -f includes/config.php' EXIT
php -r '
$template = file_get_contents("includes/config.php.simple");
foreach (["DB_HOST"=>"127.0.0.1","DB_NAME"=>"homevlad_browser","DB_USER"=>"root",
          "DB_PASS"=>"fixture-only","HOMEVLAD_CANONICAL_URL"=>"http://127.0.0.1:8769",
          "ENCRYPTION_KEY"=>bin2hex(random_bytes(16))] as $name=>$value) {
    $template = str_replace("define(".var_export($name,true).", ".var_export("",true).")",
        "define(".var_export($name,true).", ".var_export($value,true).")", $template);
}
file_put_contents("includes/config.php", $template);
'
# The runner's MariaDB is disposable. Starting PHP directly starts no cron
# workers, notification services, backup jobs or services from Compose.
MYSQL_PWD=fixture-only mariadb --host=127.0.0.1 --user=root homevlad_browser < install/sql-install.sql
php docker/migrate.php
MYSQL_PWD=fixture-only mariadb --host=127.0.0.1 --user=root homevlad_browser < migrations/20261125_web_login_captcha.sql
php -d "session.save_path=$fixtures/sessions" tools/seed-interface-browser.php > "$fixtures/sessions.json"
printf '{"format":1,"releases":[]}\n' > backups/updates/catalog.json
# The fixture Proxmox node is a loopback record on a closed port.
export http_proxy=http://127.0.0.1:9 https_proxy=http://127.0.0.1:9 no_proxy=127.0.0.1
php -d "session.save_path=$fixtures/sessions" -S 127.0.0.1:8769 > "$fixtures/php.log" 2>&1 &
server=$!
for _ in {1..20}; do
    if curl -fsS http://127.0.0.1:8769/css/panel-interface.css > /dev/null; then break; fi
    sleep .25
done
node tools/test-interface-browser.cjs "$fixtures"
