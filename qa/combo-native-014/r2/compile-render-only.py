"""Compile an inert, hash-verified source copy into a render-only QA module.
Never require the full Quick Order source in the QA WordPress runtime.
"""
from pathlib import Path
from hashlib import sha256
import argparse
from qa_legacy_import import compile_source, SOURCE_SHA

CANDIDATE_SHA = '627de1e784b3db7df16198e52a992bb012824a52dd9bff50f178254951ab1504'
FOOTER = "add_action( 'wp_footer', static function () {"
GUARD = """<?php
// Disposable QA render-only module. No actual order handlers are present.
if (!defined('ABSPATH') || !defined('DB_NAME') || DB_NAME !== 'sangit_combo_qa'
    || !defined('WP_HOME') || WP_HOME !== 'http://combo-qa.invalid'
    || wp_get_environment_type() !== 'local' || getenv('GITHUB_ACTIONS') !== 'true'
    || getenv('RUNNER_ENVIRONMENT') !== 'github-hosted') { return; }
"""

def digest(s): return sha256(s.encode('utf-8')).hexdigest()

def slice_exact(s, start, stop):
    if s.count(start) != 1 or s.count(stop) != 1:
        raise ValueError('render anchor drift')
    a, b = s.index(start), s.index(stop)
    if a >= b: raise ValueError('render anchor order drift')
    return s[a:b]

def extract_render(candidate):
    eligible = slice_exact(candidate, 'function sangit_qo_eligible( $product ) {', '/** Air conditioners default')
    payment = slice_exact(candidate, 'function sangit_qo_vietqr_available() {', '/** Loop button:')
    if candidate.count(FOOTER) != 1 or not candidate.endswith('}, 40 );\n'):
        raise ValueError('footer anchor drift')
    render = GUARD + '\n' + eligible + payment + candidate[candidate.index(FOOTER):]
    verify_render(render)
    return render

def verify_render(render):
    # Defense in depth after exact source/candidate SHA verification. The JS
    # action name is intentionally present; its PHP handler must never exist.
    for forbidden in ('wc_create_order', 'sangit_qo_ajax_place', 'sangit_qo_ajax_quote', 'wp_ajax_',
                      '->save(', '->payment_complete(', 'update_post_meta', '$wpdb', 'wc_reduce_stock_levels',
                      'require_once', 'include_once', 'eval('):
        if forbidden in render: raise ValueError('non-render symbol: ' + forbidden)
    if render.count('add_action(') != 1 or render.count(FOOTER) != 1:
        raise ValueError('unexpected PHP hook')

def compile_render(raw):
    if digest(raw) != SOURCE_SHA: raise ValueError('source SHA mismatch')
    candidate = compile_source(raw)
    if digest(candidate) != CANDIDATE_SHA: raise ValueError('candidate SHA mismatch')
    return extract_render(candidate)

if __name__ == '__main__':
    p=argparse.ArgumentParser();p.add_argument('source', type=Path);p.add_argument('output', type=Path);a=p.parse_args()
    if a.output.exists() or a.output.resolve()==a.source.resolve(): raise SystemExit('output must be new')
    raw=a.source.read_bytes().decode('utf-8');render=compile_render(raw)
    with a.output.open('xb') as out: out.write(render.encode('utf-8'))
    print('source SHA:',digest(raw));print('candidate SHA:',CANDIDATE_SHA);print('render-only SHA:',digest(render));print('No actual order PHP handlers loaded')
