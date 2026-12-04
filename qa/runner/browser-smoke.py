"""Fixed loopback-only environment smoke; no checkout or order submission."""
import os
from playwright.sync_api import sync_playwright
assert os.environ.get('GITHUB_ACTIONS') == 'true'
assert os.environ.get('RUNNER_ENVIRONMENT') == 'github-hosted'
assert os.environ.get('GITHUB_REF', '').startswith('refs/heads/qa/')
BASE = 'http://127.0.0.1:8765'
with sync_playwright() as p:
    browser = p.chromium.launch(executable_path=os.environ['QA_CHROME'], headless=True,
        args=['--no-sandbox', '--disable-dev-shm-usage', '--no-proxy-server'])
    for width, height in ((390,844),(768,1024),(1440,900)):
        context = browser.new_context(viewport={'width':width,'height':height})
        context.route('**/*',lambda r: r.continue_() if r.request.url.startswith(BASE+'/') or r.request.url.startswith('data:') else r.abort())
        page = context.new_page()
        response=page.goto(BASE+'/wp-admin/profile.php')
        assert response and response.status==200 and page.url.startswith(BASE+'/wp-login.php')
        print(f'PASS anonymous admin redirect {width}x{height}',flush=True)
        response=page.goto(BASE+'/wp-login.php')
        assert response and response.status==200
        page.locator('#user_login').fill('qa_admin')
        page.locator('#user_pass').fill('qa-disposable-password')
        page.locator('#wp-submit').click()
        page.wait_for_load_state()
        response=page.goto(BASE+'/wp-admin/profile.php')
        assert response and response.status==200 and page.url.startswith(BASE+'/wp-admin/profile.php')
        page.locator('#your-profile').wait_for(state='visible')
        print(f'PASS real WP login/profile {width}x{height}',flush=True)
        context.close()
    browser.close()
