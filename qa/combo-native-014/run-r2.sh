#!/usr/bin/env bash
# Reviewed, fixed profile. Only runs in a disposable GitHub-hosted VM.
set -euo pipefail
[[ ${GITHUB_ACTIONS:-} == true && ${RUNNER_ENVIRONMENT:-} == github-hosted && ${RUNNER_OS:-} == Linux && ${GITHUB_REF:-} == refs/heads/qa/combo-wp-preview-native-20261204 ]] || exit 77
[[ -n ${RUNNER_TEMP:-} && -d $RUNNER_TEMP ]] || exit 77
profile=$(cd -- "$(dirname -- "$0")" && pwd)
repo=$(cd -- "$profile/../.." && pwd)
php8.3 -r 'if(PHP_MAJOR_VERSION!==8||PHP_MINOR_VERSION!==3||!extension_loaded("mysqli"))exit(77);echo PHP_VERSION,PHP_EOL;'
export QA_CHROME="$(command -v google-chrome || command -v chromium || command -v chromium-browser)"
[[ -x $QA_CHROME ]] || exit 77
qa=$(mktemp -d "$RUNNER_TEMP/combo-r2.XXXXXX")
server=''
cleanup(){ if [[ -n $server ]]; then kill "$server" 2>/dev/null || true; fi; rm -rf -- "$qa"; }
trap cleanup EXIT
# Verify immutable inputs before extraction or execution.
mkdir "$qa/core" "$qa/endpoint" "$qa/panel" "$qa/old" "$qa/r2"
for item in 'core|qa/combo-wp-preview/payload.b64|95acbd8488809c287d75b699323959046283cfef1d552d54a804b822e7dc2de5' 'endpoint|qa/combo-endpoint/payload.b64|3791d85ef7419b423da317399457fed546c3e4bba166199dee59eec7b62f2224' 'panel|qa/combo-http/assets.b64|003289c4d5f9eb755920d2cfd390da92d8b5274402a5b71705ca8dcd206a3d14' 'old|qa/combo-native-014/fixtures.b64|9c14cf3a553bd7899e011c1e225b5655e445dbcb0b574b3658b88b09d7efad2b'; do
  IFS='|' read -r name path digest <<< "$item"
  base64 -d "$repo/$path" > "$qa/$name.tar.xz"
  echo "$digest  $qa/$name.tar.xz" | sha256sum -c -
  tar -xJf "$qa/$name.tar.xz" -C "$qa/$name"
done
(cd "$qa/core"; sha256sum -c SHA256SUMS)
(cd "$qa/endpoint"; sha256sum -c SHA256SUMS)
cp "$profile/r2/"{browser.py,compile-render-only.py,fixture.php,qa_legacy_import.py,test_render.py,test_coverage.py} "$qa/r2/"
cp "$qa/old/qa-legacy-patch.py" "$qa/r2/"
(cd "$qa/r2"; sha256sum -c <<'SUM'
f6112b5bf5840e608944441abae66538c58e0c54c9d9a0087bb1d700ada28fb0  browser.py
d2c5a43d3782a8a78326c3c27fbb5243a933a90f5296d4c47ecbe04f0ed27459  compile-render-only.py
f2a93a5e883c20e45936eaf71bda72c5685f110b5ddb5ee41cf02c8bdca79c19  fixture.php
f8022504f98a4c7aefb5e8bec04029f3d8df61ffe0f78167a138069d3790f9e1  qa_legacy_import.py
81b68e057532428bbb0c344a4459c4fccf8f0a09398c3312754e39ec433e3c0e  test_render.py
0dd4d108cf914d748e24288d36fe322e00dce596498d351854c84a59f3226739  test_coverage.py
dcd520b9b5210102a9ab2bb531685ee8dd4fd91626522a42c52f71fe5dda8cb8  qa-legacy-patch.py
SUM
python3 test_render.py
python3 test_coverage.py
python3 compile-render-only.py "$profile/quick-order.php" render-only-quick-order.php
echo '3736bfbbe6f0697426cf2434a51cebf78d63243a28dddcdc66384ebc15afa3a1  render-only-quick-order.php' | sha256sum -c -
php8.3 -l render-only-quick-order.php
php8.3 -l fixture.php)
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
# Prior native regression suites also seed exactly the synthetic pilot products.
php8.3 "$qa/core/native.php" | tee "$qa/core-results.txt"
grep -Fx 'NATIVE WP+WC 14 PASS / 0 FAIL (synthetic catalog and eligibility)' "$qa/core-results.txt"
cp "$qa/core/"{quote.php,preview.php,wp-preview.php} "$qa/endpoint/"
php8.3 "$qa/endpoint/tests/native-endpoint.php" | tee "$qa/endpoint-results.txt"
grep -Fx 'NATIVE ENDPOINT 15 PASS / 0 FAIL (CLI dispatch; WP/WC, synthetic catalog/eligibility, not HTTP)' "$qa/endpoint-results.txt"
# Copy only hash-verified render-only and preview files into the fresh site.
mu="$QA_WP_ROOT/wp-content/mu-plugins"
assets="$mu/combo-http"
mkdir "$assets"
cp "$qa/core/"{quote.php,preview.php,wp-preview.php} "$assets/"
cp "$qa/endpoint/"{qa-endpoint.php,pilot-policy.php} "$assets/"
cp "$qa/panel/"{panel.php,panel.js,preview.js,panel.css,qa-transport.js} "$assets/"
cp "$qa/old/"quick-order-preview.{php,js,css} "$assets/"
cp "$qa/r2/render-only-quick-order.php" "$assets/"
(cd "$assets"; sha256sum -c <<'SUM'
8bb0ade29526b51fdee32fcd2a4d3f16ada9728e6be2244b231e2f78dcf76522  quote.php
88e3cda17943a7fde83ad101b1bbea8790f6baba3a024c2d6284249481493f37  preview.php
a1c8fc2fa261ae030e36b66bb8ca27987222ebd42637a2aae3baa39c0d3b37eb  wp-preview.php
2a8ee735d4e462e888739aeeb24e98f17737595e065bd50cb9006965365a033e  qa-endpoint.php
0838e27cdea105161b1c2d4b8f32703275f3344256efefda068ad1aa05ceca12  pilot-policy.php
2fab8303cf9bb68b3d7528b8242cf90bdeb25c27642d4a1ad4fcc5df0f137f4e  panel.php
81c88f02c2c5213e6b6f329477a20e99c64ef696abcc21c93388551058326f7f  panel.js
ad868cdfe38a34594232644a9fe597d732375e9aae9b0ad71315a169ef7c7c6e  preview.js
f0ac45bdb535ad8b7d43362e44ba8d291816bbd1eb854db6491d2951d714a0cc  panel.css
d2c857f61c2a50a0fe6cb60f73cd3237ae8fd5d248e2d0244593866216ab5bb2  qa-transport.js
5f62dc8e8106df4dc81980b24d049db4d702eb12aeb61f473d5761d66f016f67  quick-order-preview.css
e4cddfffc90b5aa9981a03df47381f9b93e2b4d535e24b6f6738e23849e661a4  quick-order-preview.js
6f3069e0a29c0fa3ccb7ccf25920ee2bac43ab1d32894b7abf7942879f6f293e  quick-order-preview.php
3736bfbbe6f0697426cf2434a51cebf78d63243a28dddcdc66384ebc15afa3a1  render-only-quick-order.php
SUM
find . -name '*.php' -print0 | xargs -0 -n1 php8.3 -l)
cp "$qa/r2/fixture.php" "$mu/combo-r2-fixture.php"
php8.3 -r 'require getenv("QA_WP_ROOT")."/wp-load.php";if(DB_NAME!=="sangit_combo_qa"||home_url()!=="http://combo-qa.invalid"||function_exists("sangit_qo_ajax_place")||function_exists("sangit_qo_ajax_quote")||has_action("wp_ajax_nopriv_sangit_qo_place")||has_action("wp_ajax_nopriv_sangit_qo_quote")||!has_action("wp_ajax_sangit_qo_place")||!has_action("wp_ajax_sangit_combo_preview_qa"))exit(77);echo "PASS render-only handlers and synthetic trap\n";'
# The .invalid hostname resolves only to loopback on this disposable VM.
echo '127.0.0.1 combo-qa.invalid' | sudo tee -a /etc/hosts >/dev/null
sudo sysctl -w net.ipv4.ip_unprivileged_port_start=80
python3 -m venv "$qa/venv"
"$qa/venv/bin/pip" install --disable-pip-version-check playwright==1.56.0
php8.3 -S 127.0.0.1:80 -t "$QA_WP_ROOT" > "$qa/http.log" 2>&1 &
server=$!
ready=0
for i in {1..20}; do
  if curl --noproxy '*' -fsS --max-time 3 http://combo-qa.invalid/wp-login.php >/dev/null; then ready=1; break; fi
  sleep 1
done
[[ $ready == 1 ]] || { tail -50 "$qa/http.log"; exit 1; }
"$qa/venv/bin/python" "$qa/r2/browser.py" | tee "$qa/http-results.txt"
grep -Fx 'NATIVE QUICK ORDER HTTP 54 PASS / 0 FAIL (disposable WP/WC, actual legacy modal, synthetic catalog/legacy quote/order trap)' "$qa/http-results.txt"
php8.3 -r 'require getenv("QA_WP_ROOT")."/wp-load.php";if(count(wc_get_orders(["limit"=>1,"return"=>"ids","type"=>"shop_order"]))!==0||wc_get_product(70538)->get_stock_quantity()!==5||wc_get_product(70540)->get_stock_quantity()!==5)exit(1);echo "PASS zero orders, pilot stock unchanged\n";'
echo 'COMBO R2 NATIVE QA PASS / NO DEPLOY'
