#!/usr/bin/env bash
# P3B isolated transport QA; no source deploy, no live endpoints.
set -euo pipefail
[[ ${GITHUB_ACTIONS:-} == true && ${RUNNER_ENVIRONMENT:-} == github-hosted && ${RUNNER_OS:-} == Linux && ${GITHUB_REF:-} == refs/heads/qa/combo-wp-preview-native-20261204 ]] || exit 77
[[ -n ${RUNNER_TEMP:-} && -d $RUNNER_TEMP ]] || exit 77
profile=$(cd -- "$(dirname -- "$0")" && pwd)
repo=$(cd -- "$profile/../.." && pwd)
php8.3 -r 'if(PHP_MAJOR_VERSION!==8||PHP_MINOR_VERSION!==3||!extension_loaded("mysqli"))exit(77);echo PHP_VERSION,PHP_EOL;'
node --version
qa=$(mktemp -d "$RUNNER_TEMP/combo-p3b.XXXXXX")
trap 'rm -rf -- "$qa"' EXIT
base64 -d "$profile/payload.b64" > "$qa/payload.tar.xz"
echo "63548dac7be13d54a4d5439cd81b1cf2c4a5332b50eff46a0d499cf8f55a25e0  $qa/payload.tar.xz" | sha256sum -c -
tar -xJf "$qa/payload.tar.xz" -C "$qa"
(cd "$qa"; sha256sum -c SHA256SUMS)
# 0.1.7: reproduce native null-cache failure and require literal boolean true.
# Original 0.1.6 archive and every original file have already passed SHA checks.
python3 - "$qa" <<'PY'
from pathlib import Path
import sys
root=Path(sys.argv[1])
p=root/'candidate/admin-preview.php'
s=p.read_text()
a='return wp_using_ext_object_cache();'
assert s.count(a)==1
p.write_text(s.replace(a,'return wp_using_ext_object_cache() === true;'))
p=root/'tests/contract.php'
s=p.read_text()
a="        $b=A::bundle();test('authorized bundle',"
assert s.count(a)==1
s=s.replace(a,"        $cache=null;test('uninitialized cache bundle denied',A::bundle()===null);test('uninitialized cache fail closed',status($body)===503);\n        $cache=1;test('nonboolean cache bundle denied',A::bundle()===null);test('nonboolean cache fail closed',status($body)===503);$cache=true;\n"+a)
a="        test('real no-cache-backend bundle denied',A::bundle()===null);"
assert s.count(a)==1
s=s.replace(a,a+"\n        wp_using_ext_object_cache(false);test('real explicit false cache fail closed',status($body)===503);")
p.write_text(s)
PY
(cd "$qa"; sha256sum -c <<'SUM'
3acc6ac25f0c3d91acfee5eaa70b28d71a576e5620176d2ed672c0eee28e417e  candidate/admin-preview.php
6c51cfb45bc2572fd821bcf2a03e5731c0254bd24f0b505c01c205611cc46234  candidate/admin-transport.js
c449e6f34c12e541278f39bdee79479348940f25f4901b8a87d5d4020790c1a9  tests/contract.php
dd8b053629ea8a139571bcef3001015bb9646159225ed4ae27eac06d703f22ed  tests/release-fixture.php
c5239ee6e0171118c32f3b23c897c660a93f4bdb1bc5ed4b1ca03776ca4fb7e8  tests/transport.mjs
SUM
)
base="$repo/qa/combo-production-off/production.php"
echo "d4b028f3f339ecbe0fc28b401ccebf809e991d35a4eb2dc7151daedca26a4207  $base" | sha256sum -c -
find "$qa/candidate" "$qa/tests" -name '*.php' -print0 | xargs -0 -n1 php8.3 -l
node --input-type=module --check < "$qa/candidate/admin-transport.js"
php8.3 -r 'require $argv[1];if(class_exists("SangIT\\Combo\\Production\\AdminPreview",false))exit(1);echo "PASS direct entry inert\n";' "$qa/candidate/admin-preview.php"
php8.3 "$qa/tests/contract.php" off "$base" | tee "$qa/off.txt"
grep -Fx 'OFF 10 PASS / 0 FAIL' "$qa/off.txt"
php8.3 "$qa/tests/contract.php" on | tee "$qa/on.txt"
grep -Fx 'ON 38 PASS / 0 FAIL' "$qa/on.txt"
node "$qa/tests/transport.mjs" | tee "$qa/transport.txt"
grep -Fx 'TRANSPORT 21 PASS / 0 FAIL' "$qa/transport.txt"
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
# Test actual native WP OFF, then fixture-enabled auth/nonce/negative paths; no real cache or provider enabled.
php8.3 "$qa/tests/contract.php" native-off "$base" | tee "$qa/native-off.txt"
grep -Fx 'NATIVE-OFF 10 PASS / 0 FAIL' "$qa/native-off.txt"
php8.3 "$qa/tests/contract.php" native-on | tee "$qa/native-on.txt"
grep -Fx 'NATIVE-ON 24 PASS / 0 FAIL' "$qa/native-on.txt"
echo 'P3B TRANSPORT QA PASS (native CLI negative gates + local doubles; no production activation)'
