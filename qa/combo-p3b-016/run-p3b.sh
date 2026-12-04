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


# P3B.2 lifecycle candidate and browser fixture. No live HTTP, production WP, or deployment.
ui="$qa/lifecycle"
assets="$qa/lifecycle-assets"
mkdir "$ui" "$assets" "$qa/ui-panel" "$qa/ui-old"
base64 -d "$profile/integration/payload.b64" > "$qa/lifecycle.tar.xz"
echo '04a162088dc5e2921b6031597501fc80237c2d2c1311d4516e8791bff4117c3c  '"$qa/lifecycle.tar.xz" | sha256sum -c -
tar -xJf "$qa/lifecycle.tar.xz" -C "$ui"
(cd "$ui"; sha256sum -c SHA256SUMS)
for item in 'ui-panel|qa/combo-http/assets.b64|003289c4d5f9eb755920d2cfd390da92d8b5274402a5b71705ca8dcd206a3d14' 'ui-old|qa/combo-native-014/fixtures.b64|9c14cf3a553bd7899e011c1e225b5655e445dbcb0b574b3658b88b09d7efad2b'; do
  IFS='|' read -r name path digest <<< "$item"
  base64 -d "$repo/$path" > "$qa/$name.tar.xz"
  echo "$digest  $qa/$name.tar.xz" | sha256sum -c -
  tar -xJf "$qa/$name.tar.xz" -C "$qa/$name"
done
cp "$qa/ui-panel/"{panel.js,preview.js,panel.php,panel.css} "$assets/"
cp "$qa/ui-old/"quick-order-preview.{js,php,css} "$assets/"
cp "$qa/candidate/admin-transport.js" "$assets/"
(cd "$assets"; sha256sum -c <<'SUM'
6c51cfb45bc2572fd821bcf2a03e5731c0254bd24f0b505c01c205611cc46234  admin-transport.js
f0ac45bdb535ad8b7d43362e44ba8d291816bbd1eb854db6491d2951d714a0cc  panel.css
81c88f02c2c5213e6b6f329477a20e99c64ef696abcc21c93388551058326f7f  panel.js
2fab8303cf9bb68b3d7528b8242cf90bdeb25c27642d4a1ad4fcc5df0f137f4e  panel.php
ad868cdfe38a34594232644a9fe597d732375e9aae9b0ad71315a169ef7c7c6e  preview.js
5f62dc8e8106df4dc81980b24d049db4d702eb12aeb61f473d5761d66f016f67  quick-order-preview.css
e4cddfffc90b5aa9981a03df47381f9b93e2b4d535e24b6f6738e23849e661a4  quick-order-preview.js
6f3069e0a29c0fa3ccb7ccf25920ee2bac43ab1d32894b7abf7942879f6f293e  quick-order-preview.php
SUM
)
node --input-type=module --check < "$ui/candidate/admin-lifecycle.js"
php8.3 -l "$ui/tests/host.php"
python3 -m py_compile "$ui/tests/browser.py"
node "$ui/tests/lifecycle.mjs" | tee "$qa/lifecycle-results.txt"
grep -Fx 'LIFECYCLE 33 PASS / 0 FAIL (Node contract doubles)' "$qa/lifecycle-results.txt"
export QA_CHROME="$(command -v google-chrome || command -v chromium || command -v chromium-browser)"
[[ -x "$QA_CHROME" ]] || exit 77
python3 -m venv "$qa/lifecycle-venv"
"$qa/lifecycle-venv/bin/pip" install --disable-pip-version-check playwright==1.56.0
"$qa/lifecycle-venv/bin/python" "$ui/tests/browser.py" --assets "$assets" --candidate "$ui/candidate" --php php8.3 | tee "$qa/lifecycle-browser.txt"
grep -Fx 'ADMIN LIFECYCLE 271 PASS / 0 FAIL (local browser, synthetic legacy caller and quote)' "$qa/lifecycle-browser.txt"
echo 'P3B.2 UI LIFECYCLE FIXTURE PASS / NO DEPLOY'


# P3B.3: native HTTP with render-only legacy source. Disposables only.
native="$profile/native-http"
[[ $(git hash-object "$native/compile.py") == ee3121fdd57c93e7f957656c70eaae4e3d75eb22 ]]
[[ $(git hash-object "$native/fixture.php") == ca9217e5210cb97dcc3c541a1bed78509b130b4b ]]
[[ $(git hash-object "$native/browser.py") == 67cf8340bf503a2130ac72a2d216725c7e2ec036 ]]
python3 -m py_compile "$native/compile.py" "$native/browser.py"
php8.3 -l "$native/fixture.php"
mkdir "$qa/native-core"
base64 -d "$repo/qa/combo-wp-preview/payload.b64" > "$qa/native-core.tar.xz"
echo '95acbd8488809c287d75b699323959046283cfef1d552d54a804b822e7dc2de5  '"$qa/native-core.tar.xz" | sha256sum -c -
tar -xJf "$qa/native-core.tar.xz" -C "$qa/native-core"
(cd "$qa/native-core"; sha256sum -c SHA256SUMS)
# Existing native fixture seeds the two synthetic products, not real store records.
php8.3 "$qa/native-core/native.php" | tee "$qa/native-core-results.txt"
grep -Fx 'NATIVE WP+WC 14 PASS / 0 FAIL (synthetic catalog and eligibility)' "$qa/native-core-results.txt"
# CLI suite intentionally leaves no persistent pilot inventory; seed a distinct HTTP fixture.
[[ $(git hash-object "$native/seed.php") == 121042ef2cf586d307f9d64a7c63701b8c26052f ]]
php8.3 -l "$native/seed.php"
php8.3 "$native/seed.php" | tee "$qa/http-seed.txt"
grep -Fx 'HTTP FIXTURE SEED PASS' "$qa/http-seed.txt"
# Independent process readback proves fixture survives CLI exit.
php8.3 -r 'require getenv("QA_WP_ROOT")."/wp-load.php";if(DB_NAME!=="sangit_combo_qa"||WP_HOME!=="http://combo-qa.invalid")exit(77);foreach([70538=>["QC-12IU36A",7490000],70540=>["GC-18IS33",11490000]] as $id=>$e){$p=wc_get_product($id);if(!$p||!$p->is_type("simple")||$p->get_sku()!==$e[0]||(int)$p->get_price()!==$e[1]||$p->get_stock_quantity()!==5||!$p->is_purchasable()||!$p->is_in_stock())exit(1);}if(!get_user_by("login","qa_combo_subscriber")||count(wc_get_orders(["limit"=>1,"return"=>"ids"]))!==0)exit(1);echo "PASS independent HTTP fixture readback 2/2, subscriber, zero orders\n";'
# Read-only fixture inventory after native pricing tests. Never create/repair real products here.
php8.3 -r 'require getenv("QA_WP_ROOT")."/wp-load.php";if(DB_NAME!=="sangit_combo_qa"||WP_HOME!=="http://combo-qa.invalid"||wp_get_environment_type()!=="local")exit(77);foreach([70538,70540] as $id){$p=wc_get_product($id);echo "QA INVENTORY ".$id." ".json_encode($p?["exists"=>true,"sku"=>$p->get_sku(),"status"=>$p->get_status(),"price"=>$p->get_price(),"stock"=>$p->get_stock_quantity(),"purchasable"=>$p->is_purchasable(),"in_stock"=>$p->is_in_stock()]:["exists"=>false]).PHP_EOL;}'
mu="$QA_WP_ROOT/wp-content/mu-plugins"
http="$mu/combo-p3b-http"
mkdir "$http" "$qa/http-cache"
export QA_P3B_CACHE="$qa/http-cache"
cp "$assets/"{panel.js,preview.js,panel.php,panel.css,quick-order-preview.php,quick-order-preview.js,quick-order-preview.css,admin-transport.js} "$http/"
cp "$qa/native-core/"{quote.php,preview.php,wp-preview.php} "$http/"
cp "$qa/candidate/admin-preview.php" "$http/"
cp "$ui/candidate/admin-lifecycle.js" "$http/"
cp "$base" "$http/production.php"
(cd "$http"; sha256sum -c <<'SUM'
3acc6ac25f0c3d91acfee5eaa70b28d71a576e5620176d2ed672c0eee28e417e  admin-preview.php
6c51cfb45bc2572fd821bcf2a03e5731c0254bd24f0b505c01c205611cc46234  admin-transport.js
a09035d1074e5d509d503343c6a330a166b654f675ae1797e03bb7c523660bce  admin-lifecycle.js
d4b028f3f339ecbe0fc28b401ccebf809e991d35a4eb2dc7151daedca26a4207  production.php
8bb0ade29526b51fdee32fcd2a4d3f16ada9728e6be2244b231e2f78dcf76522  quote.php
88e3cda17943a7fde83ad101b1bbea8790f6baba3a024c2d6284249481493f37  preview.php
a1c8fc2fa261ae030e36b66bb8ca27987222ebd42637a2aae3baa39c0d3b37eb  wp-preview.php
SUM
)
# Only a QA clone flips the two release gates. The actual OFF candidate remains byte-identical.
python3 - "$http" <<'PY'
from pathlib import Path
import sys
p=Path(sys.argv[1]);s=(p/'production.php').read_text()
for a in ("'enabled' => false","'service_area_confirmed' => false"):
    assert s.count(a)==1
    s=s.replace(a,a.replace('false','true'))
(p/'production-on.php').write_text(s)
PY
python3 "$native/compile.py" "$repo/qa/combo-native-014/quick-order.php" "$http/render-only.php"
find "$http" -name '*.php' -print0 | xargs -0 -n1 php8.3 -l
cp "$native/fixture.php" "$mu/combo-p3b-http-fixture.php"
echo '127.0.0.1 combo-qa.invalid' | sudo tee -a /etc/hosts >/dev/null
sudo sysctl -w net.ipv4.ip_unprivileged_port_start=80
server=''
cleanup_native(){ if [[ -n $server ]]; then kill "$server" 2>/dev/null || true; wait "$server" 2>/dev/null || true; fi; rm -rf -- "$qa"; }
trap cleanup_native EXIT
for mode in off nocache on; do
  QA_P3B_MODE="$mode" php8.3 -S 127.0.0.1:80 -t "$QA_WP_ROOT" > "$qa/http-$mode.log" 2>&1 &
  server=$!
  ready=0
  for i in {1..20}; do
    if curl --noproxy '*' -fsS --max-time 3 http://combo-qa.invalid/wp-login.php >/dev/null; then ready=1; break; fi
    sleep 1
  done
  [[ $ready == 1 ]] || { echo "HTTP bootstrap failed: $mode"; exit 1; }
  if ! "$qa/lifecycle-venv/bin/python" "$native/browser.py" "$mode" | tee "$qa/http-$mode-results.txt"; then
    echo "Native HTTP fixture failed: $mode"
    # Isolated fixture only: capture server errors and method/path/status, not cookie or POST headers.
    grep -E 'PHP (Fatal error|Warning|Parse error)|Uncaught|Stack trace|thrown in|\[[1-5][0-9][0-9]\]: (GET|POST)' "$qa/http-$mode.log" | tail -60 | sed -E 's/\?[^ ]*/?[redacted]/g' || true
    exit 1
  fi
  kill "$server"; wait "$server" 2>/dev/null || true; server=''
done
grep -Fx 'NATIVE HTTP OFF 6 PASS / 0 FAIL' "$qa/http-off-results.txt"
grep -Fx 'NATIVE HTTP NOCACHE 5 PASS / 0 FAIL' "$qa/http-nocache-results.txt"
grep -Fx 'NATIVE HTTP ON 62 PASS / 0 FAIL' "$qa/http-on-results.txt"
# Cross-process atomicity smoke of the ISOLATED QA cache only, not hosting cache.
export QA_P3B_MODE=on
for i in {1..4}; do
  php8.3 -r 'require getenv("QA_WP_ROOT")."/wp-load.php";echo wp_cache_add("user_".str_repeat("f",64),1,"sangit_combo_admin_preview",2)?"ADMITTED\n":"DENIED\n";' > "$qa/cache-$i.txt" &
done
wait
[[ $(grep -hxc ADMITTED "$qa"/cache-*.txt | awk '{s+=$1}END{print s}') == 1 ]]
echo 'PASS isolated atomic cache: 1/4 admissions across native WP processes'
unset QA_P3B_MODE
php8.3 -r 'require getenv("QA_WP_ROOT")."/wp-load.php";if(count(wc_get_orders(["limit"=>1,"return"=>"ids","type"=>"shop_order"]))!==0||wc_get_product(70538)->get_stock_quantity()!==5||wc_get_product(70540)->get_stock_quantity()!==5)exit(1);echo "PASS no orders and unchanged synthetic stock\n";'
echo 'P3B.3 NATIVE HTTP QA PASS / NO DEPLOY'


# Exact P4/P5 0.2.0 APCu native fork test. Disposable hosted runner only.
mkdir "$qa/p4-apcu"
base64 -d "$profile/p4p5/apcu.b64" > "$qa/p4-apcu.tar.xz"
echo "8963a92c1b2287f1275f47477602118273194556c6d32c4d95d07ac4a788e1fb  $qa/p4-apcu.tar.xz" | sha256sum -c -
tar -xJf "$qa/p4-apcu.tar.xz" -C "$qa/p4-apcu"
(cd "$qa/p4-apcu"; sha256sum -c <<'SUM'
7730c1da6d3358dbc46ac5b427450a06f7e19a1d9bfa7ad4a7e40912c67d17be  lib/rate-limiter.php
6cf17e5703bd8acfe3f82794643e55250a23a7725ac7f10c5159ff8e36d4bd7c  tests/native-apcu.php
SUM
)
if ! php8.3 -d apc.enable_cli=1 -r 'exit(function_exists("apcu_enabled")&&apcu_enabled()?0:1);'; then
  sudo apt-get update -qq
  sudo apt-get install -y --no-install-recommends php8.3-apcu
fi
php8.3 -l "$qa/p4-apcu/lib/rate-limiter.php"
php8.3 -l "$qa/p4-apcu/tests/native-apcu.php"
php8.3 -d apc.enable_cli=1 "$qa/p4-apcu/tests/native-apcu.php" | tee "$qa/p4-apcu-results.txt"
grep -Fx 'NATIVE CLI APCU 3 PASS / 0 FAIL (fork shared segment only; NOT hosting LSAPI proof)' "$qa/p4-apcu-results.txt"


# Native Woo P4/P5 0.2.1 QA only. Reuse the already verified disposable WP fixture.
p5="$qa/p4p5-native"
mkdir "$p5"
cat "$profile/p4p5/woo-01.b64" "$profile/p4p5/woo-02.b64" "$profile/p4p5/woo-03.b64" "$profile/p4p5/woo-04.b64" | base64 -d > "$qa/p4p5-native.tar.xz"
echo "5a75db2fc314b8254265fdecf436bd91d745e97e301657ff8cad0efe7cf3e717  $qa/p4p5-native.tar.xz" | sha256sum -c -
tar -xJf "$qa/p4p5-native.tar.xz" -C "$p5"
mkdir -p "$p5/tests"
cp "$qa/native-core/quote.php" "$p5/lib/quote.php"
cp "$qa/p4-apcu/lib/rate-limiter.php" "$p5/lib/rate-limiter.php"
cp "$qa/p4-apcu/tests/native-apcu.php" "$p5/tests/native-apcu.php"
echo "eab0cebf4d057476da015b019f922d3102033e7ddca68429cf5e0b520658c40c  $p5/native/run-native.sh" | sha256sum -c -
# 0.2.2 compatibility repair. Verify the original artifact before deriving a reviewed candidate.
(cd "$p5"; sha256sum -c native-SHA256SUMS)
python3 - "$p5" <<'PY'
from pathlib import Path
from hashlib import sha256
import sys
root=Path(sys.argv[1])
p=root/'lib/mysql-options.php'
s=p.read_text()
assert sha256(p.read_bytes()).hexdigest()=='34b23e844498ac1d4fad68bae7e310ebfb0eb94a3a3319c571f903483c483d97'
a="""        $r=$this->one('SELECT @@in_transaction AS in_tx, @@autocommit AS autocommit');
        if(!$r||(string)$r['in_tx']!=='0'||(string)$r['autocommit']!=='1')throw new \\RuntimeException('existing_tx');
        if(!$this->db->query('SET TRANSACTION ISOLATION LEVEL READ COMMITTED')||!$this->db->begin_transaction())throw new \\RuntimeException('begin');"""
b="""        // MySQL does not expose MariaDB's @@in_transaction variable.
        $r=$this->one('SELECT @@session.autocommit AS autocommit');
        if(!$r||(string)$r['autocommit']!=='1')throw new \\RuntimeException('existing_tx');
        // Next-transaction SET (not SESSION) rejects an already active transaction on both engines.
        // Never issue BEGIN or rollback on failure: either could affect a caller-owned transaction.
        try {
            if(!$this->db->query('SET TRANSACTION ISOLATION LEVEL READ COMMITTED'))throw new \\RuntimeException('transaction_gate',$this->db->errno);
        } catch(\\Throwable $e) {
            throw new \\RuntimeException((int)$e->getCode()===1568?'existing_tx':'transaction_gate',0,$e);
        }
        if(!$this->db->begin_transaction())throw new \\RuntimeException('begin');"""
assert s.count(a)==1
p.write_text(s.replace(a,b))
assert sha256(p.read_bytes()).hexdigest()=='5ae30431becf0aff667b0dee207b9b0014fa9da1aedd2ee4e9b8dffd4e5345e2'
p=root/'native/woo-test.php'
s=p.read_text()
a='$ledger=new Reservation(new MySqlOptions($db,$table,false,true));'
b="""// Reproduce the original prepare fault on MySQL; MariaDB is allowed to support it.
$originalErrno=0;try{$old=$db->prepare('SELECT @@in_transaction AS in_tx, @@autocommit AS autocommit');if($old===false)$originalErrno=$db->errno;else $old->close();}catch(mysqli_sql_exception $e){$originalErrno=$e->getCode();}
$isMaria=str_contains(strtolower($db->server_info),'mariadb');
ck('original transaction guard diagnostic', $isMaria?$originalErrno===0:$originalErrno===1193);
echo 'DB engine '.($isMaria?'MariaDB':'MySQL').' original_prepare_errno='.$originalErrno.PHP_EOL;
$rows=new MySqlOptions($db,$table,false,true);
// Guard against caller-owned transactions, including a real uncommitted write.
$probe='sangit_combo_qa_tx_'.bin2hex(random_bytes(12));
$peer=new mysqli('localhost',DB_USER,DB_PASSWORD,DB_NAME,0,'/var/run/mysqld/mysqld.sock');
$db->begin_transaction();
try {
 $i=$db->prepare("INSERT INTO qa_combo_options (option_name,option_value,autoload) VALUES (?,'fixture','no')");$i->bind_param('s',$probe);$i->execute();$i->close();
 $called=false;$denied=false;try{$rows->atomic(function()use(&$called){$called=true;});}catch(RuntimeException $e){$denied=$e->getMessage()==='existing_tx';}
 ck('existing transaction denied before callback',$denied&&!$called);
 $q=$peer->prepare('SELECT COUNT(*) AS n FROM qa_combo_options WHERE option_name=?');$q->bind_param('s',$probe);$q->execute();ck('caller transaction not committed',(int)$q->get_result()->fetch_assoc()['n']===0);$q->close();
 $q=$db->prepare('SELECT COUNT(*) AS n FROM qa_combo_options WHERE option_name=?');$q->bind_param('s',$probe);$q->execute();ck('caller transaction not rolled back',(int)$q->get_result()->fetch_assoc()['n']===1);$q->close();
}finally{$db->rollback();$peer->close();}
$db->autocommit(false);try{$denied=false;try{$rows->atomic(static fn()=>throw new LogicException('unexpected callback'));}catch(RuntimeException $e){$denied=$e->getMessage()==='existing_tx';}ck('autocommit disabled denied',$denied);}finally{$db->autocommit(true);}
ck('transaction gate restored',$rows->atomic(static fn()=>true)===true);
$ledger=new Reservation($rows);"""
assert s.count(a)==1
p.write_text(s.replace(a,b))
assert sha256(p.read_bytes()).hexdigest()=='a003145808682a53c14bcce630f3b635be9a3efd93cc5fe427340ee30e214e48'
p=root/'native-SHA256SUMS'
s=p.read_text()
for old,new in [('34b23e844498ac1d4fad68bae7e310ebfb0eb94a3a3319c571f903483c483d97','5ae30431becf0aff667b0dee207b9b0014fa9da1aedd2ee4e9b8dffd4e5345e2'),('d1920f570ef2658620054f468b234368a6bb6e1f1ce3eb12947ab6bd93dfee6c','a003145808682a53c14bcce630f3b635be9a3efd93cc5fe427340ee30e214e48')]:
    assert s.count(old)==1
    s=s.replace(old,new)
p.write_text(s)
PY
php8.3 -l "$p5/lib/mysql-options.php"
bash "$p5/native/run-native.sh"


# P4/P5 concurrent native order and exact VietQR gateway QA. Disposable DB only.
[[ $(git hash-object "$profile/p4p5/extra.php") == a43280aed76153769c38502a05647f2b44f53af2 ]]
[[ $(git hash-object "$profile/p4p5/gateway-1.0.3.php") == 470e348af4c010e304ab2b916f7c7235b7ab90de ]]
echo "5e28e866375277a77e81fbdd0de9d42367959d4bbfd6c9aecac89eacaa3e3fd4  $profile/p4p5/gateway-1.0.3.php" | sha256sum -c -
cp "$profile/p4p5/extra.php" "$p5/native/extra.php"
php8.3 -l "$p5/native/extra.php"
gateway="$QA_WP_ROOT/wp-content/plugins/sangit-vietqr-payment/sangit-vietqr-payment.php"
mkdir "$(dirname "$gateway")"
cp "$profile/p4p5/gateway-1.0.3.php" "$gateway"
# Synthetic, deliberately non-real bank and account. No real QR fetch or payment.
php8.3 -r 'require getenv("QA_WP_ROOT")."/wp-load.php";if(DB_NAME!=="sangit_combo_qa"||WP_HOME!=="http://combo-qa.invalid"||wp_get_environment_type()!=="local"||!WP_HTTP_BLOCK_EXTERNAL||!DISABLE_WP_CRON||count(wc_get_orders(["limit"=>1,"return"=>"ids"]))!==0)exit(77);update_option("woocommerce_sangit_vietqr_settings",["enabled"=>"yes","bank_id"=>"QATEST","account_no"=>"QAFIXTURE","account_name"=>"QA ONLY","note_prefix"=>"QA","template"=>"compact2"]);require_once ABSPATH."wp-admin/includes/plugin.php";$e=activate_plugin("sangit-vietqr-payment/sangit-vietqr-payment.php");if(is_wp_error($e))throw new RuntimeException("fixture activation");echo "PASS disposable gateway fixture activation\n";'
php8.3 "$p5/native/extra.php" original | tee "$qa/gateway-original.txt"
grep -Fx 'GATEWAY ORIGINAL DEFECT REPRODUCTION 3 PASS / NOT ACCEPTANCE' "$qa/gateway-original.txt"
# Derive reviewed payment-instructions guard ONLY in disposable QA, preserve original source.
python3 - "$gateway" <<'PY'
from pathlib import Path
from hashlib import sha256
import sys
p=Path(sys.argv[1])
s=p.read_text()
assert sha256(p.read_bytes()).hexdigest()=='5e28e866375277a77e81fbdd0de9d42367959d4bbfd6c9aecac89eacaa3e3fd4'
pairs=[
("if ( ! $order || $this->id !== $order->get_payment_method() ) {","if ( ! $order instanceof WC_Order || ! $this->can_render_payment( $order ) ) {"),
("if ( $sent_to_admin || ! $order instanceof WC_Order || $this->id !== $order->get_payment_method() ) {","if ( $sent_to_admin || ! $order instanceof WC_Order || ! $this->can_render_payment( $order ) ) {"),
("if ( '' === $this->bank_id || '' === $this->account_no || 'VND' !== $order->get_currency() ) {","if ( ! $this->can_render_payment( $order ) ) {"),
]
for a,b in pairs:
    assert s.count(a)==1,a
    s=s.replace(a,b)
a="\t\t\tprivate function get_qr_url( WC_Order $order ) {"
b="""\t\t\t/** Only unpaid, payable VND orders may expose bank instructions. */
\t\t\tprivate function can_render_payment( WC_Order $order ) {
\t\t\t\t$amount = $order->get_total();
\t\t\t\treturn 'yes' === $this->enabled
\t\t\t\t\t&& $order->get_id() > 0
\t\t\t\t\t&& $this->id === $order->get_payment_method()
\t\t\t\t\t&& $order->has_status( array( 'pending', 'on-hold' ) )
\t\t\t\t\t&& ! $order->is_paid() && ! $order->get_date_paid()
\t\t\t\t\t&& 'VND' === $order->get_currency()
\t\t\t\t\t&& '' !== $this->bank_id && '' !== $this->account_no
\t\t\t\t\t&& is_numeric( $amount ) && is_finite( (float) $amount ) && (float) $amount > 0
\t\t\t\t\t&& (float) $order->get_total_refunded() === 0.0;
\t\t\t}

"""+a
assert s.count(a)==1
p.write_text(s.replace(a,b))
print("GATEWAY GUARD CANDIDATE SHA256",sha256(p.read_bytes()).hexdigest())
PY
php8.3 -l "$gateway"
for mode in legacy hpos; do
  QA_ORDER_MODE="$mode" php8.3 -r 'require getenv("QA_WP_ROOT")."/wp-load.php";if(DB_NAME!=="sangit_combo_qa"||WP_HOME!=="http://combo-qa.invalid"||wp_get_environment_type()!=="local"||count(wc_get_orders(["limit"=>1,"return"=>"ids"]))!==0)exit(77);update_option("woocommerce_custom_orders_table_data_sync_enabled","no");update_option("woocommerce_custom_orders_table_enabled",getenv("QA_ORDER_MODE")==="hpos"?"yes":"no");'
  php8.3 "$p5/native/extra.php" "$mode" | tee "$qa/extra-$mode.txt"
done
grep -Fx 'NATIVE EXTRA legacy 24 PASS / 0 FAIL (concurrent real WC CRUD, synthetic gateway, no external QR or money)' "$qa/extra-legacy.txt"
grep -Fx 'NATIVE EXTRA hpos 24 PASS / 0 FAIL (concurrent real WC CRUD, synthetic gateway, no external QR or money)' "$qa/extra-hpos.txt"
echo 'P4/P5 NATIVE CONCURRENCY AND GATEWAY QA PASS / NO DEPLOY'
