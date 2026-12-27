"""Optional offline browser checks. Use synthetic HTML from verify.php only."""
import csv
import json
import os
from pathlib import Path
import sys
from urllib.parse import parse_qs, urlsplit

from playwright.sync_api import sync_playwright

base = Path(sys.argv[1]) if len(sys.argv) > 1 else Path(__file__).resolve().parent
assets = (Path(sys.argv[2]) if len(sys.argv) > 2 else Path(__file__).resolve().parents[1]) / 'assets'
css = (assets / 'larissa.css').read_text()
js = (assets / 'larissa.js').read_text()
rows = list(csv.DictReader((base/'report.csv').read_text().splitlines()))
jr = json.loads((base/'report.json').read_text())
assert len(rows) == len(jr['results']) == 9
assert all(r['run_id'] == jr['run_id'] for r in rows)
for r, q in zip(rows, jr['results']):
    assert all(str(q[k]) == r[k] for k in q)
print('CSV and JSON observations agree.')
origin = 'https://test.invalid/'
screens = os.getenv('LARISSA_SCREENSHOTS')
calls = []
errors = []


def setup(browser, mode='dashboard', width=930, mock='ok', scripts=True):
    page = browser.new_page(viewport={'width': width, 'height': 850}, java_script_enabled=scripts)
    page.set_default_timeout(3500)
    page.on('pageerror', lambda error: errors.append(str(error)))
    content = (base / (mode + '.html')).read_text()
    if mode != 'report':
        # These existing fixtures exercise the individual checks inside both disclosures.
        for section in ('lr-advanced', 'lr-individual'):
            content = content.replace(f'id="{section}">', f'id="{section}" open>')
        content = '<!doctype html><html><body style="margin:0">' + content + '</body></html>'

    def intercept(route):
        req = route.request
        if not req.url.startswith(origin):
            errors.append('Unexpected address')
            return route.abort()
        if req.resource_type == 'stylesheet':
            return route.fulfill(content_type='text/css', body=css)
        if req.resource_type == 'script':
            return route.fulfill(content_type='application/javascript', body=js)
        if req.method == 'POST':
            calls.append(parse_qs(req.post_data))
            return route.fulfill(content_type='text/html; charset=utf-8', body='<p>Received</p>')
        return route.fulfill(content_type='text/html; charset=utf-8', body=content)
    page.route('**/*', intercept)
    if mock:
        page.add_init_script("""
            window.calls = [];
            window.ExternalModules = { Larissa: {ajax: async (action, data) => {
                sessionStorage.setItem('last', JSON.stringify([action,data]));
                window.calls.push([action,data]);
                const mode = """ + json.dumps(mock) + """;
                if (mode === 'error') throw new Error('HIDDEN_ERROR_TEXT');
                if (mode === 'ok') return {ok:true, run:'0123456789abcdef01234567'};
                return {ok:false, status:Number(mode)};
            }}};
        """)
    page.goto(origin)
    if mode != 'report':
        page.wait_for_function("getComputedStyle(document.querySelector('.lr-row:last-child')).display === 'grid'")
    return page


def screenshot(page, label):
    if screens:
        page.screenshot(path=str(Path(screens) / (label + '.png')), full_page=True)


with sync_playwright() as playwright:
    browser = playwright.chromium.launch(executable_path=os.getenv('LARISSA_CHROMIUM'))
    for mode in ['empty', 'dashboard', 'earlier', 'report']:
        for width in [930, 390, 640, 320]:
            page = setup(browser, mode, width)
            assert page.evaluate('document.body.scrollWidth <= innerWidth'), (width, mode)
            if width in (390, 930):
                screenshot(page, mode+str(width))
            if mode != 'report':
                assert 'Â·' not in page.locator('#lr-panel').inner_text()
                assert page.locator('.lr-row button').count() == 9
                assert page.locator('.lr-row button[value="ENV-01"]').evaluate('(b)=>b.form.id') == 'larissa-run-form'
                page.locator('.lr-help summary').click()
                assert page.locator('.lr-guide strong').count() == 3
                page.locator('.lr-row summary').first.click()
                assert page.locator('.lr-row details[open]').count() == 1
                assert page.evaluate('document.body.scrollWidth <= innerWidth'), (width, mode, 'open')
                if mode == 'dashboard':
                    page.locator('summary', has_text='Run history').click()
                    assert page.locator('.lr-history a').count() == 2
                    assert page.locator('button[name="larissa_format"]').count() == 3
                    assert page.locator('#lr-advanced form').count() == 2
                    assert page.evaluate('document.body.scrollWidth <= innerWidth'), (width, 'history')
                    if width == 930:
                        screenshot(page, 'expanded')
                assert page.evaluate('calls.length') == 0
            else:
                assert page.locator('article').count() == 9
            page.close()
    print('Four views passed at four widths.')
    page = setup(browser, 'empty')
    page.locator('.lr-primary').click()
    page.wait_for_url('**/*larissa_run=0123456789abcdef01234567#lr-individual')
    action, data = page.evaluate("JSON.parse(sessionStorage.getItem('last'))")
    assert action == 'larissa-run' and data['larissa_check'] == 'all' and data['larissa_previous'] == 'empty'
    assert data['larissa_context'].startswith('17.3.34|') and len(data) == 3
    assert parse_qs(urlsplit(page.url).query)['page'] == ['dashboard']
    page.close()
    for code, text in [('403', 'Access denied'), ('409', 'changed'), ('422', 'review interval'), ('429', 'five seconds'),
                       ('503', 'could not be confirmed'), ('error', 'No automatic retry')]:
        page = setup(browser, mock=code)
        btn = page.locator('.lr-row button[value="DB-01"]')
        btn.click()
        feedback = page.locator('#lr-feedback').inner_text()
        assert text in feedback and 'HIDDEN_ERROR_TEXT' not in feedback
        assert page.evaluate('calls.length') == 1 and page.evaluate('calls[0][1].larissa_check') == 'DB-01'
        assert not calls and btn.is_enabled()
        if code == 'error':
            with page.expect_navigation():
                btn.click()
            assert len(calls) == 1 and calls.pop()['larissa_check'] == ['DB-01']
        page.close()
    for scripts in (True, False):
        page = setup(browser, mock=None, scripts=scripts)
        with page.expect_navigation():
            page.locator('.lr-row button[value="ENV-01"]').click()
        request = calls.pop()
        assert request['larissa_check'] == ['ENV-01'] and request['larissa_previous'] == [jr['run_id']]
        assert request['redcap_csrf_token'] and 'larissa_context' in request
        page.close()
    assert not errors and not calls, errors
    print('AJAX success, error handling, and form fallback passed.')
    browser.close()
