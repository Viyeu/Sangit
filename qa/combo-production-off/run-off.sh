#!/usr/bin/env bash
# P3A isolated, dormant library test. No deployment and no public endpoint.
set -euo pipefail
[[ ${GITHUB_ACTIONS:-} == true && ${RUNNER_ENVIRONMENT:-} == github-hosted && ${RUNNER_OS:-} == Linux && ${GITHUB_REF:-} == refs/heads/qa/combo-wp-preview-native-20261204 ]] || exit 77
[[ -n ${RUNNER_TEMP:-} && -d $RUNNER_TEMP ]] || exit 77
profile=$(cd -- "$(dirname -- "$0")" && pwd)
repo=$(cd -- "$profile/../.." && pwd)
php8.3 -r 'if(PHP_MAJOR_VERSION!==8||PHP_MINOR_VERSION!==3||!extension_loaded("mysqli"))exit(77);echo PHP_VERSION,PHP_EOL;'
qa=$(mktemp -d "$RUNNER_TEMP/combo-off.XXXXXX")
trap 'rm -rf -- "$qa"' EXIT
mkdir "$qa/core" "$qa/endpoint" "$qa/panel" "$qa/old" "$qa/candidate"
# Reconstruct exactly the 11 files in the approved local candidate, outside webroot.
for item in 'core|qa/combo-wp-preview/payload.b64|95acbd8488809c287d75b699323959046283cfef1d552d54a804b822e7dc2de5' 'endpoint|qa/combo-endpoint/payload.b64|3791d85ef7419b423da317399457fed546c3e4bba166199dee59eec7b62f2224' 'panel|qa/combo-http/assets.b64|003289c4d5f9eb755920d2cfd390da92d8b5274402a5b71705ca8dcd206a3d14' 'old|qa/combo-native-014/fixtures.b64|9c14cf3a553bd7899e011c1e225b5655e445dbcb0b574b3658b88b09d7efad2b'; do
 IFS='|' read -r name path digest <<< "$item"
 base64 -d "$repo/$path" > "$qa/$name.tar.xz"
 echo "$digest  $qa/$name.tar.xz" | sha256sum -c -
 tar -xJf "$qa/$name.tar.xz" -C "$qa/$name"
done
(cd "$qa/core"; sha256sum -c SHA256SUMS)
(cd "$qa/endpoint"; sha256sum -c SHA256SUMS)
echo 'b8f398911e646e98bbd8aad427aac52e806754cec6458e70e1fe283ba703f616  '"$profile/off.php" | sha256sum -c -
c="$qa/candidate"
cp "$qa/core/"{quote.php,preview.php,wp-preview.php} "$c/"
cp "$qa/panel/"{panel.php,panel.js,preview.js,panel.css} "$c/"
cp "$qa/old/"quick-order-preview.{php,js,css} "$c/"
cp "$profile/production.php" "$c/"
(cd "$c"; sha256sum -c <<'SUM'
f0ac45bdb535ad8b7d43362e44ba8d291816bbd1eb854db6491d2951d714a0cc  panel.css
81c88f02c2c5213e6b6f329477a20e99c64ef696abcc21c93388551058326f7f  panel.js
2fab8303cf9bb68b3d7528b8242cf90bdeb25c27642d4a1ad4fcc5df0f137f4e  panel.php
ad868cdfe38a34594232644a9fe597d732375e9aae9b0ad71315a169ef7c7c6e  preview.js
88e3cda17943a7fde83ad101b1bbea8790f6baba3a024c2d6284249481493f37  preview.php
d4b028f3f339ecbe0fc28b401ccebf809e991d35a4eb2dc7151daedca26a4207  production.php
5f62dc8e8106df4dc81980b24d049db4d702eb12aeb61f473d5761d66f016f67  quick-order-preview.css
e4cddfffc90b5aa9981a03df47381f9b93e2b4d535e24b6f6738e23849e661a4  quick-order-preview.js
6f3069e0a29c0fa3ccb7ccf25920ee2bac43ab1d32894b7abf7942879f6f293e  quick-order-preview.php
8bb0ade29526b51fdee32fcd2a4d3f16ada9728e6be2244b231e2f78dcf76522  quote.php
a1c8fc2fa261ae030e36b66bb8ca27987222ebd42637a2aae3baa39c0d3b37eb  wp-preview.php
SUM
[[ $(find . -type f | wc -l) -eq 11 ]]
find . -name '*.php' -print0 | xargs -0 -n1 php8.3 -l
for file in *.js; do node --input-type=module --check < "$file"; done
)
php8.3 -l "$profile/off.php"
php8.3 -r 'require $argv[1];if(class_exists("SangIT\\Combo\\Production\\Release",false))exit(1);echo "PASS direct entry inert\n";' "$c/production.php"
php8.3 "$profile/off.php" "$c" | tee "$qa/off-contract.txt"
grep -Fx 'PRODUCTION OFF 16 PASS / 0 FAIL (local contract doubles)' "$qa/off-contract.txt"
# Fresh WordPress/Woo, never a copy of a live database or wp-config.
curl --proto '=https' -fsSL --retry 2 --max-time 90 https://wordpress.org/latest.tar.gz -o "$qa/wp.tar.gz"
curl --proto '=https' -fsSL --retry 2 --max-time 90 https://downloads.wordpress.org/plugin/woocommerce.11.3.1.zip -o "$qa/woo.zip"
(cd "$qa"; sha256sum -c <<'SUM'
053857d980eaee8702c617c685948becb9be2523ba0dcbc98e4dbb2300367c79  wp.tar.gz
1502600c738840f7f9ebfa2f11e1aaff087221a5fc5a2006c51be2d874ae2a09  woo.zip
SUM
)
tar -xzf "$qa/wp.tar.gz" -C "$qa"
unzip -q "$qa/woo.zip" -d "$qa/wordpress/wp-content/plugins"
export QA_WP_ROOT="$qa/wordpress" WP_ENVIRONMENT_TYPE=local
sudo systemctl start mysql.service
socket=/var/run/mysqld/mysqld.sock
[[ -S $socket ]] || exit 77
if sudo mysql --protocol=socket --socket="$socket" -e 'SELECT 1' >/dev/null 2>&1; then
  db=(sudo mysql --protocol=socket --socket="$socket")
else
  db=(env MYSQL_PWD=root mysql -uroot --protocol=socket --socket="$socket")
fi
"${db[@]}" <<'SQL'
CREATE DATABASE sangit_combo_qa;
CREATE USER 'sangit_combo_qa'@'localhost' IDENTIFIED BY 'disposable-combo-qa-only';
GRANT ALL PRIVILEGES ON sangit_combo_qa.* TO 'sangit_combo_qa'@'localhost';
SQL
cat > "$QA_WP_ROOT/wp-config.php" <<'PHP'
<?php
define('DB_NAME','sangit_combo_qa');
define('DB_USER','sangit_combo_qa');
define('DB_PASSWORD','disposable-combo-qa-only');
define('DB_HOST','localhost:/var/run/mysqld/mysqld.sock');
define('DB_CHARSET','utf8mb4');
define('DB_COLLATE','');
define('WP_HOME','http://combo-qa.invalid');
define('WP_SITEURL',WP_HOME);
define('WP_HTTP_BLOCK_EXTERNAL',true);
define('DISABLE_WP_CRON',true);
define('AUTOMATIC_UPDATER_DISABLED',true);
define('WP_DEBUG',false);
$table_prefix='qa_combo_';
if (!defined('ABSPATH')) define('ABSPATH',__DIR__.'/');
require_once ABSPATH.'wp-settings.php';
PHP
mkdir "$QA_WP_ROOT/wp-content/mu-plugins"
cat > "$QA_WP_ROOT/wp-content/mu-plugins/qa-no-mail.php" <<'PHP'
<?php
if (DB_NAME!=='sangit_combo_qa'||WP_HOME!=='http://combo-qa.invalid'||wp_get_environment_type()!=='local') exit(77);
add_filter('pre_wp_mail','__return_true');
PHP
php8.3 -r 'define("WP_INSTALLING",true);require getenv("QA_WP_ROOT")."/wp-load.php";if(DB_NAME!=="sangit_combo_qa"||WP_HOME!=="http://combo-qa.invalid"||wp_get_environment_type()!=="local"||get_bloginfo("version")!=="7.1.5"||is_blog_installed())exit(77);require_once ABSPATH."wp-admin/includes/upgrade.php";wp_install("Combo isolated QA","qa_admin","qa@example.invalid",false,"","qa-disposable-password");wp_installing(false);update_option("woocommerce_currency","VND");update_option("woocommerce_calc_taxes","no");update_option("woocommerce_manage_stock","yes");require_once ABSPATH."wp-admin/includes/plugin.php";$e=activate_plugin("woocommerce/woocommerce.php");if(is_wp_error($e))throw new RuntimeException($e->get_error_message());echo "PASS disposable bootstrap\n";'
# Run OFF in native WP before any Combo provider/fixture classes or order handlers.
php8.3 "$profile/off.php" "$c" native | tee "$qa/off-native.txt"
grep -Fx 'PRODUCTION OFF 17 PASS / 0 FAIL (native WP)' "$qa/off-native.txt"
# Verify no orders or active preview handlers after explicit OFF calls.
php8.3 -r 'require getenv("QA_WP_ROOT")."/wp-load.php";if(!defined("WC_VERSION")||WC_VERSION!=="11.3.1"||count(wc_get_orders(["limit"=>1,"return"=>"ids"]))!==0||has_action("wp_ajax_sangit_qo_place")||has_action("wp_ajax_nopriv_sangit_qo_place")||has_action("wp_ajax_sangit_combo_preview")||has_action("wp_ajax_nopriv_sangit_combo_preview"))exit(1);echo "PASS isolated no-order and no-public-hook baseline\n";'
# Re-run existing native CLI regression on separately verified source; do not load the full legacy theme.
php8.3 "$qa/core/native.php" | tee "$qa/core-results.txt"
grep -Fx 'NATIVE WP+WC 14 PASS / 0 FAIL (synthetic catalog and eligibility)' "$qa/core-results.txt"
cp "$qa/core/"{quote.php,preview.php,wp-preview.php} "$qa/endpoint/"
php8.3 "$qa/endpoint/tests/native-endpoint.php" | tee "$qa/endpoint-results.txt"
grep -Fx 'NATIVE ENDPOINT 15 PASS / 0 FAIL (CLI dispatch; WP/WC, synthetic catalog/eligibility, not HTTP)' "$qa/endpoint-results.txt"
php8.3 -r 'require getenv("QA_WP_ROOT")."/wp-load.php";if(count(wc_get_orders(["limit"=>1,"return"=>"ids"]))!==0||wc_get_product(70538)->get_stock_quantity()!==5||wc_get_product(70540)->get_stock_quantity()!==5)exit(1);echo "PASS no orders and unchanged synthetic stock\n";'
echo 'P3A PRODUCTION OFF NATIVE QA PASS / NO DEPLOY'
