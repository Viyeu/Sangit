#!/usr/bin/env bash
set -euo pipefail
# Fixed environment-only smoke. No production URL, credentials or plugin source.
[[ ${GITHUB_ACTIONS:-} == true && ${RUNNER_ENVIRONMENT:-} == github-hosted && ${GITHUB_REF:-} == refs/heads/qa/* && ${RUNNER_OS:-} == Linux ]] || { echo 'BLOCKED: disposable QA runner required'; exit 77; }
[[ -n ${RUNNER_TEMP:-} && -d $RUNNER_TEMP ]] || exit 77
script_dir=$(cd -- "$(dirname -- "$0")" && pwd)
php8.3 -r 'if(PHP_MAJOR_VERSION!==8||PHP_MINOR_VERSION!==3||!extension_loaded("mysqli")) exit(77); echo PHP_VERSION,PHP_EOL;'
for cmd in mysql curl unzip tar sha256sum python3; do command -v "$cmd" >/dev/null; done
export QA_CHROME="$(command -v google-chrome || command -v chromium || command -v chromium-browser)"
[[ -x $QA_CHROME ]] || exit 77
qa=$(mktemp -d "$RUNNER_TEMP/sangit-env.XXXXXX")
server=''
cleanup(){ if [[ -n $server ]]; then kill "$server" 2>/dev/null || true; fi; rm -rf -- "$qa"; }
trap cleanup EXIT
# Exact URLs and SHA from the known successful prior environment. Drift fails closed.
curl --proto '=https' -fsSL --retry 2 --max-time 90 https://wordpress.org/latest.tar.gz -o "$qa/wp.tar.gz"
curl --proto '=https' -fsSL --retry 2 --max-time 90 https://downloads.wordpress.org/plugin/woocommerce.11.3.1.zip -o "$qa/woo.zip"
(cd "$qa"; sha256sum -c <<'SUM'
053857d980eaee8702c617c685948becb9be2523ba0dcbc98e4dbb2300367c79  wp.tar.gz
1502600c738840f7f9ebfa2f11e1aaff087221a5fc5a2006c51be2d874ae2a09  woo.zip
SUM
)
tar -xzf "$qa/wp.tar.gz" -C "$qa"
unzip -q "$qa/woo.zip" -d "$qa/wordpress/wp-content/plugins"
export QA_WP_ROOT="$qa/wordpress"
# GitHub's disposable local MySQL service only, Unix socket only.
sudo systemctl start mysql.service
socket=/var/run/mysqld/mysqld.sock
[[ -S $socket ]] || exit 77
# No IF NOT EXISTS: fail closed if any preexisting database/user conflicts.
if sudo mysql --protocol=socket --socket="$socket" -e 'SELECT 1' >/dev/null 2>&1; then
  db=(sudo mysql --protocol=socket --socket="$socket")
else
  db=(env MYSQL_PWD=root mysql -uroot --protocol=socket --socket="$socket")
fi
"${db[@]}" <<'SQL'
CREATE DATABASE sangit_qa_env;
CREATE USER 'sangit_qa_env'@'localhost' IDENTIFIED BY 'synthetic-env-only';
GRANT ALL PRIVILEGES ON sangit_qa_env.* TO 'sangit_qa_env'@'localhost';
SQL
cat > "$QA_WP_ROOT/wp-config.php" <<'PHP'
<?php
define('DB_NAME','sangit_qa_env');
define('DB_USER','sangit_qa_env');
define('DB_PASSWORD','synthetic-env-only');
define('DB_HOST','localhost:/var/run/mysqld/mysqld.sock');
define('DB_CHARSET','utf8mb4');
define('DB_COLLATE','');
define('WP_HOME','http://127.0.0.1:8765');
define('WP_SITEURL',WP_HOME);
define('WP_ENVIRONMENT_TYPE','local');
define('WP_HTTP_BLOCK_EXTERNAL',true);
define('DISABLE_WP_CRON',true);
define('AUTOMATIC_UPDATER_DISABLED',true);
define('WP_DEBUG',false);
$table_prefix='qa_env_';
if (!defined('ABSPATH')) define('ABSPATH',__DIR__.'/');
require_once ABSPATH.'wp-settings.php';
PHP
mkdir "$QA_WP_ROOT/wp-content/mu-plugins"
cat > "$QA_WP_ROOT/wp-content/mu-plugins/qa-env-only.php" <<'PHP'
<?php
if (DB_NAME !== 'sangit_qa_env' || WP_HOME !== 'http://127.0.0.1:8765' || wp_get_environment_type() !== 'local') { exit(77); }
add_filter('pre_wp_mail','__return_true');
PHP
php8.3 "$script_dir/bootstrap.php"
php8.3 "$script_dir/verify.php"
python3 -m venv "$qa/venv"
"$qa/venv/bin/pip" install --disable-pip-version-check playwright==1.56.0
php8.3 -S 127.0.0.1:8765 -t "$QA_WP_ROOT" > "$qa/http.log" 2>&1 &
server=$!
ready=0
for i in {1..20}; do
  if curl --noproxy '*' -fsS --max-time 3 http://127.0.0.1:8765/wp-login.php >/dev/null; then ready=1; break; fi
  sleep 1
done
[[ $ready == 1 ]] || { tail -50 "$qa/http.log"; exit 1; }
"$qa/venv/bin/python" "$script_dir/browser-smoke.py"
php8.3 "$script_dir/verify.php"
echo 'SANGIT QA ENVIRONMENT SMOKE PASS (not Combo acceptance or production E2E)'
