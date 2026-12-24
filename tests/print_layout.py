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
    args = parser.parse_args()
    full = check(args.directory / 'packet.html', 10)
    assert 'Validation evidence remains incomplete' in full
    for name in ('VMP', 'IQ', 'OQ', 'PQ', 'RTM', 'RISK', 'VSR', 'CHG', 'EVID'):
        single = check(args.directory / f'{name}.html', 1)
        assert f'LAR-SAMPLE-{name}' in single and f'LAR-SAMPLE-{name}' in full
    if args.stress:
        text = check(args.stress)
        for name, count in [('ROLE', 140), ('STEP', 75)]:
            for index in range(1, count+1):
                assert f'{name}{index:03}' in text, (name, index)
        for index in range(1, 52):
            assert text.count(f'profile/LAYOUT-{index:02}-'+'x'*52) == 2, ("Mapping missing", index)
        assert 'Original baseline unavailable' in text and '22dec268f91c40a6b7120041' in text
