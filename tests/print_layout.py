"""Optional print regression check, outside the REDCap package.

Generate fictional HTML with php tools/preview.php OUTPUT and optionally
php tests/print-stress.php > OUTPUT/stress.html. With WeasyPrint 70, PyMuPDF
and DejaVu Sans installed, run python tests/print_layout.py OUTPUT
or add --stress OUTPUT/stress.html to exercise long entries as well.
"""

import argparse
import itertools
from pathlib import Path

import fitz
from weasyprint import HTML
from weasyprint.urls import URLFetcher


def check_geometry(page):
    assert abs(page.rect.width - 612) < .01 and abs(page.rect.height - 792) < .01, "Letter size"
    text = page.get_text()
    assert 'Return to dashboard' not in text and 'Ctrl+P' not in text, 'Preview controls printed'
    assert 'LARISSA' in text and 'SAMPLE ONLY' in text.upper(), "Missing running head"
    assert 'For review' in text and 'No approval or release decision' in text, "Missing review footer"
    words = page.get_text('words')
    for x, y, right, bottom, word, *_ in words:
        assert 47 <= x and right <= 565 and y >= 1 and bottom <= 781, ("Outside page", word)
        assert bottom <= 35 or (54 < y and bottom <= 746) or y > 758, ("Margin collision", word)
    for a, b in itertools.combinations(words, 2):
        height = min(a[3], b[3]) - max(a[1], b[1])
        if height <= 2.1:
            continue
        width = min(a[2], b[2]) - max(a[0], b[0])
        assert width < .8, ("Overlapping words", a[4], b[4])
    return text


def check(path, pages=None):
    fetcher = URLFetcher(allowed_protocols=(), fail_on_errors=True)
    data = HTML(string=path.read_text(encoding='utf-8'), url_fetcher=fetcher).write_pdf()
    with fitz.open(stream=data, filetype='pdf') as document:
        if pages is not None:
            assert len(document) == pages, (path.name, len(document), "pages instead of", pages)
        text = ''.join(check_geometry(page) for page in document)
        print(f"{path.name} passed on {len(document)} Letter page(s)")
        return text


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('directory', type=Path)
    parser.add_argument('--stress', type=Path)
    parser.add_argument('--change', type=Path)
    parser.add_argument('--rehearsal', type=Path, help='Output directory from tools/rehearsal.php')
    parser.add_argument('--qualification', type=Path, help='Output directory from LARISSA_OQ_PREVIEW')
    parser.add_argument('--system', type=Path, help='Output directory from LARISSA_SYSTEM_PREVIEW')
    args = parser.parse_args()
    full = check(args.directory / 'packet.html', 13)
    assert 'Validation evidence remains incomplete' in full
    for name in ('VMP', 'IQ', 'OQ', 'PQ', 'RTM', 'RISK', 'VSR', 'CHG', 'EVID'):
        single = check(args.directory / f'{name}.html', {'CHG': 3, 'VSR': 2}.get(name, 1))
        assert f'LAR-SAMPLE-{name}' in single and f'LAR-SAMPLE-{name}' in full
        if name in ('CHG', 'VSR'):
            for marker in ('Validation evidence remains incomplete', '8 verified', '7 unresolved',
                           'review/WEB-01', 'R-06', 'R-10', 'R-11', 'R-12', 'R-13', 'R-14', 'R-15'):
                assert marker in single, (name, "Missing finding", marker)
        if name == 'CHG':
            for marker in ('DEMO-CHG-042', '17.3.33', '17.3.34', 'MAN-OQ-02', 'DOC-IQ-01',
                           'Unresolved requirements', 'Review and disposition'):
                assert marker in single, ("Missing change detail", marker)
    if args.qualification:
        for name in ('OQ', 'CHG', 'VSR', 'ALL'):
            text = " ".join(check(args.qualification / f'{name}.html').split())
            for marker in ('Logic and functional tests', 'REDCap framework functions', 'profile/OQ-EM1',
                           'profile/OQ-09', 'profile/OQ-F01', 'Fictional offline example'):
                assert marker in text, (name, 'Missing qualification evidence', marker)
            if name in ('OQ', 'ALL'):
                for marker in ('QA-09-2 100.00 show', 'QA-18-6 show', 'getSelectedCheckboxes', 'requireInteger'):
                    assert marker in text, (name, 'Missing test procedure or result', marker)
            if name in ('CHG', 'ALL'):
                for marker in ('DEMO-06', 'Regression', 'Selected codes 1+3'):
                    assert marker in text, (name, 'Missing functional regression', marker)
    if args.rehearsal:
        for name, pages in [('packet', 16), ('VSR', 3), ('CHG', 4)]:
            text = check(args.rehearsal / f'{name}.html', pages)
            for marker in ('Fictional offline example', '3 verified', '3 unresolved', 'Review priorities',
                           'DEV-107', 'DEV-123', 'EV-API-01', 'EV-API-02', 'RT-107', 'REUSE-02',
                           'Unassigned follow-up', 'Validation evidence remains incomplete'):
                assert marker in text, (name, 'Missing rehearsal evidence', marker)
            if name != 'VSR':
                for marker in ('Plan changes', 'Evidence reference changes', 'PQ-ECONSENT'):
                    assert marker in text, (name, 'Missing change comparison', marker)
    if args.change:
        text = check(args.change)
        for marker in ('OQ-LOGOUT', 'OQ-AUDIT', 'IQ-RECOVERY', 'DEV-123', 'Quality lead',
                       'INV-07', 'Historical', 'Reused', 'REVIEW-22', 'TEST-001', 'TEST-002',
                       '1 verified', '2 unresolved', 'Validation evidence remains incomplete'):
            assert marker in text, ('Missing change rehearsal detail', marker)
    if args.stress:
        text = check(args.stress)
        for name, count in [('ROLE', 140), ('STEP', 75)]:
            for index in range(1, count+1):
                assert f'{name}{index:03}' in text, (name, index)
        for index in range(1, 52):
            # Each mapping appears in IQ, RTM and the standalone change register.
            assert text.count(f'profile/LAYOUT-{index:02}-'+'x'*52) == 3, ("Mapping missing", index)
        assert 'Original baseline unavailable' in text and '22dec268f91c40a6b7120041' in text
    if args.system:
        for scenario in ('first', 'change', 'retest'):
            for code in ('ALL', 'CHG'):
                text = ' '.join(check(args.system / f'{scenario}-{code}.html').split())
                for marker in ('Fictional offline example', 'Verify System', 'profile/OQ-EM4', 'profile/OQ-EM5'):
                    assert marker.replace(' ', '') in text.replace(' ', ''), (scenario, code, 'Missing system result', marker)
                if scenario == 'first':
                    assert 'No earlier compatible full profile' in text and 'Validation evidence remains incomplete' in text
                if scenario == 'change':
                    assert 'Regression' in text and 'profile/OQ-EM1' in text.replace(' ', '')
                if scenario == 'retest':
                    assert 'IQ-DB' in text and 'Validation evidence remains incomplete' in text
