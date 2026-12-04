#!/usr/bin/env bash
set -euo pipefail
[[ "${GITHUB_ACTIONS:-}" == true && "${RUNNER_ENVIRONMENT:-}" == github-hosted ]] || { echo "Only disposable GitHub hosted runner"; exit 77; }
[[ "$(php -r 'echo PHP_MAJOR_VERSION.".".PHP_MINOR_VERSION;')" == 8.3 ]] || exit 1
php -r 'if (!extension_loaded("mysqli")) exit(77);'
qa="$(mktemp -d "$RUNNER_TEMP/price-wp.XXXXXX")"
trap 'rm -rf -- "$qa"' EXIT
curl -fsSL --retry 2 --max-time 60 https://wordpress.org/latest.tar.gz -o "$qa/wp.tar.gz"
sha256sum "$qa/wp.tar.gz"
tar -xzf "$qa/wp.tar.gz" -C "$qa"
sudo systemctl start mysql.service
socket=/var/run/mysqld/mysqld.sock
[[ -S "$socket" ]] || exit 77
if sudo mysql --protocol=socket --socket="$socket" -e 'SELECT 1' >/dev/null 2>&1; then
  sudo mysql --protocol=socket --socket="$socket" <<'SQL'
CREATE DATABASE sangit_price_qa;
CREATE USER 'sangit_price_qa'@'localhost' IDENTIFIED BY 'disposable-qa-only-011';
GRANT ALL PRIVILEGES ON sangit_price_qa.* TO 'sangit_price_qa'@'localhost';
SQL
else
  MYSQL_PWD=root mysql -uroot --protocol=socket --socket="$socket" <<'SQL'
CREATE DATABASE sangit_price_qa;
CREATE USER 'sangit_price_qa'@'localhost' IDENTIFIED BY 'disposable-qa-only-011';
GRANT ALL PRIVILEGES ON sangit_price_qa.* TO 'sangit_price_qa'@'localhost';
SQL
fi
cat > "$qa/wordpress/wp-config.php" <<'PHP'
<?php
define('DB_NAME','sangit_price_qa');
define('DB_USER','sangit_price_qa');
define('DB_PASSWORD','disposable-qa-only-011');
define('DB_HOST','localhost:/var/run/mysqld/mysqld.sock');
define('DB_CHARSET','utf8mb4');
define('DB_COLLATE','');
define('WP_HOME','http://price-qa.invalid');
define('WP_SITEURL','http://price-qa.invalid');
define('WP_HTTP_BLOCK_EXTERNAL',true);
define('DISABLE_WP_CRON',true);
define('AUTOMATIC_UPDATER_DISABLED',true);
define('WP_DEBUG',false);
$table_prefix='qa_price_';
if (!defined('ABSPATH')) define('ABSPATH',__DIR__.'/');
require_once ABSPATH.'wp-settings.php';
PHP
export QA_WP_ROOT="$qa/wordpress"
export QA_CANDIDATE="$PWD/candidate"
python3 - <<'PY'
import pathlib, os
p=pathlib.Path(os.environ['QA_CANDIDATE'])/'tests/render.php'
s=p.read_text()
part=s[s.index('$ids='):s.index('$out=sangit_qd_service_price_render')]
(pathlib.Path(os.environ['QA_WP_ROOT'])/'price-fixture.php').write_text('<?php\n'+part)
PY
php -l native-wp.php
php native-wp.php install
for c in normal dynamic absent unit other-route; do php native-wp.php "$c"; done
echo 'NATIVE WORDPRESS 5/5 PASS (real WP core + DB, synthetic catalog; not LiteSpeed runtime)'
