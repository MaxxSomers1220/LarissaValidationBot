# Building and testing Larissa v0.3.4

Run these commands from a source checkout outside the web root. Python 3.9+ and its standard library can build the archive. The offline PHP tests require PHP CLI 8.0+ with the tokenizer extension. No REDCap installation, credentials, database, Composer package or private data is needed for these tests.

## Package

```sh
python3 tools/package.py
python3 -m zipfile -l dist/larissa_v0.3.4.zip
python3 -m zipfile -e dist/larissa_v0.3.4.zip dist
```

Use a clean staging directory before extracting. The builder uses an explicit list of 23 runtime and documentation files plus a generated manifest. It reads the module version from the entry class, fixes ZIP timestamps, rejects symbolic links and verifies the contents. A different archive already at the output path must be moved before rebuilding. Only the deployment ZIP is for the cloud administrator. The GitHub source archive includes development tools.

## Profile simulation

Run `php -S 127.0.0.1:18087 -t mock` outside the web root. Open the loopback address and choose Healthy with Pre-upgrade. After ten seconds choose Failed upgrade with Post-upgrade and the previous baseline. Expect three regressions. Misconfigured exercises security warnings. Run `python3 smoke.py` with the mock idle to automate this workflow. No REDCap authentication is simulated here. Keep mock-data private and outside the deployment. Only the mock uses file storage.

For new profile checks update profiles/Library.php, mock/fixtures.php and tests/profiles.php. Increment CHECK_REVISIONS in profiles/Runs.php when evaluator or input semantics change. Keep revision history stable. Update the profile VERSION alongside the module version.

## Offline checks

```sh
php tests/profiles.php
php tests/integrity.php
php tests/baselines.php dist/larissa_v0.3.4
python3 tests/release.py dist/larissa_v0.3.4
php tests/larissa-preflight.php dist/larissa_v0.3.4
php tests/verify.php dist/larissa_v0.3.4 minimum
php tests/verify.php dist/larissa_v0.3.4 other
php tests/verify.php dist/larissa_v0.3.4 target
php tests/verify.php dist/larissa_v0.3.4 drift
php tests/verify.php dist/larissa_v0.3.4 unknown
```

The preflight checks packaging, configuration and PHP syntax. The test double simulates the host framework, a scalar database result, module settings and log operations. The five modes supply the declared minimum, a separate sample version, two adjacent patch versions and an unavailable release. To check local version bounds append the installed numeric x.y.z release to the preflight command. Omission skips only the REDCap version comparison. The v0.1.0 fixture contains synthetic observations generated with a mock host. The tests exercise page guards, direct calls, AJAX and form submissions, legacy data, stale results, partial rechecks, storage failures, paging, settings, redaction and exports.

Local tests used PHP CLI 8.4 on Linux. They cannot establish live framework compatibility. tests/portability.php runs within verify.php. The mock deliberately requires curl and enabled API and survey flags. Real sites default to observation only. Regenerate the check catalogue with `php tools/catalogue.php > docs/test-catalogue.md`.

## Optional browser checks

With Playwright for Python and Chromium installed, generate disposable fixtures from the target case and run the browser suite. Use an isolated checkout. Fixture generation replaces the generated HTML and report files under `tests/`.

```sh
LARISSA_FIXTURES=1 php tests/verify.php dist/larissa_v0.3.4 target
python3 tests/dashboard.py tests dist/larissa_v0.3.4
```

Set `LARISSA_CHROMIUM` to the local Chromium executable if required. Browser requests are intercepted locally. The suite compares CSV and JSON output, checks four views at four viewport widths and exercises AJAX responses, form submission without a bridge, and disabled JavaScript.

## Integration on DEV

Follow the installation and first-run steps in [README.md](README.md). Review REDCap's native module security scan. Pay special attention to system-level enablement, ordinary user denial, native CSRF enforcement, JavaScript object initialization, log readback of a complete nine-check run, session expiry, and retention of prior evidence across a version switch. Test rollback before considering wider use.

For a future version, update the version, release date, documentation, checks, test expectations and archive file list together. Change the check library version when observation semantics change. Preserve old snapshot readers and verify historical expectations in every export format.

## Integrity and governance

The build emits a detached .sha256 receipt. Its first line identifies the ZIP and its second line identifies the manifest. Obtain the second digest through a trusted release channel. With trusted tools outside the installation, run:

    python3 tools/verify_release.py dist/larissa_v0.3.4 "$LARISSA_MANIFEST_SHA256"

The negative test suite derives a local test pin for fixtures only. Follow [the release checklist](docs/release-checklist.md), [security guidance](SECURITY.md) and [contribution guidance](CONTRIBUTING.md).
