"""Replay rendered links and native forms through a fresh PHP process per page."""
from html.parser import HTMLParser
import json
import os
from pathlib import Path
import subprocess
import sys
from urllib.parse import parse_qs, urlsplit

php = [os.environ.get('PHP_BINARY', 'php'), '-d', 'display_errors=stderr',
       Path(__file__).with_suffix('.php'), *sys.argv[1:2]]
logs = []


class Page(HTMLParser):
    """Read the native controls used by dashboard and profile print requests."""
    def __init__(self, html):
        super().__init__()
        self.links, self.forms, self.buttons = {}, {}, []
        self.form = self.select = None
        self.feed(html)

    def handle_starttag(self, tag, attrs):
        a = dict(attrs)
        assert '_blank' not in (a.get('target'), a.get('formtarget')), 'unexpected new tab'
        if tag == 'a' and 'href' in a:
            page = parse_qs(urlsplit(a['href']).query).get('page')
            if page:
                self.links[page[0]] = a['href']
        elif tag == 'form':
            self.form = a.get('id', len(self.forms))
            self.forms[self.form] = (a, {})
        elif tag == 'button' and 'name' in a and 'disabled' not in a:
            self.buttons.append((a.get('form', self.form), a['name'], a.get('value', '')))
        elif tag == 'input' and 'name' in a and self.form is not None:
            self.forms[self.form][1][a['name']] = a.get('value', '')
        elif tag == 'select':
            self.select = a.get('name')
        elif tag == 'option' and self.select and 'selected' in a:
            self.forms[self.form][1][self.select] = a['value']

    def handle_endtag(self, tag):
        if tag == 'form':
            self.form = None
        elif tag == 'select':
            self.select = None

    def submit(self, name, value, form=None):
        [key] = [key for key, n, v in self.buttons
                 if (n, v) == (name, value) and (form is None or key == form)]
        attrs, fields = self.forms[key]
        assert attrs['method'].lower() == 'post' and fields['redcap_csrf_token']
        return attrs['action'], {**fields, name: value}


def request(url, fields=None, expected=200, missing=False):
    data = json.dumps([url, fields, logs, missing])
    result = subprocess.run(php, input=data, text=True, stdout=subprocess.PIPE, check=True)
    status, headers, body, saved = json.loads(result.stdout)
    assert status == expected and body.strip(), (url, status, 'empty or unexpected response')
    if missing:
        assert 'Control Center' in body
    if saved:
        logs[:] = saved
    return headers, body


def export(form, reference, fmt='html', heading=''):
    headers, body = request(*form)
    mime = {'html': 'text/html', 'csv': 'text/csv', 'json': 'application/json'}
    assert headers['content-type'].startswith(mime[fmt])
    assert reference in body and form[1]['redcap_csrf_token'] not in body
    if fmt == 'html':
        assert headers['content-disposition'].startswith('inline')
        policy = {rule.strip() for rule in headers['content-security-policy'].split(';')}
        assert {"frame-ancestors 'self'", "default-src 'none'", "form-action 'none'"} <= policy
        assert heading in body and '<h1>' in body and Page(body).links['dashboard']
    else:
        assert headers['content-disposition'].startswith('attachment')
        assert 'lr-print-help' not in body
    return body


base = '/ExternalModules/?prefix=larissa&page='
start = Page(request(base + 'dashboard')[1])
headers, fallback = request(*start.submit('larissa_check', 'system'), expected=303)
location = headers['location']
assert Page(fallback).links['dashboard'] == location
dashboard = Page(request(location)[1])
ids = parse_qs(urlsplit(location).query)
packet = ids['lr_saved'][0]
for code, title in [('ALL', 'Validation documentation'), ('CHG', 'Change Control and Revalidation Report')]:
    latest = export(dashboard.submit('code', code), packet, heading=title)
    history = export(dashboard.submit('system_id', packet, 'lr-open-' + code), packet, heading=title)
    assert latest == history
profiles = Page(request(dashboard.links['profiles'])[1])
for fmt in ('html', 'json', 'csv'):
    export(dashboard.submit('larissa_format', fmt), ids['larissa_run'][0], fmt, 'Control Center verification report')
    profile = profiles.submit('action', fmt)
    export(profile, profile[1]['history'], fmt, 'Findings and changes')
    if fmt != 'html':
        export(dashboard.submit('system_id', packet, 'lr-open-' + fmt), packet, fmt)
for page, title in [('reports', 'Validation Reports'), ('requirements', 'Validation Requirements')]:
    html = request(dashboard.links[page])[1]
    assert title in html
    Page(html)
for route in ('dashboard', 'profiles', 'requirements', 'reports', 'run', 'export'):
    request(base + route, expected=403, missing=True)
print('Fresh-process navigation, redirects, inline reports and missing module responses passed.')
