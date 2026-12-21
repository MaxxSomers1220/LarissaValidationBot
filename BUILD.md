# Building and testing Larissa v0.2.0

Run these commands from a source checkout outside the web root. Python 3.9+ and its standard library can build the archive. The offline PHP tests require PHP CLI 8.0+ with the tokenizer extension. No REDCap installation, credentials, database, Composer package or private data is needed for these tests.

## Package

```sh
python3 tools/package.py
python3 -m zipfile -l dist/larissa_v0.2.0.zip
python3 -m zipfile -e dist/larissa_v0.2.0.zip dist
```

Use a clean staging directory before extracting. The builder uses an explicit list of 15 runtime and documentation files. It reads the module version from the entry class, fixes ZIP timestamps, rejects symbolic links and verifies the contents. A different archive already at the output path must be moved before rebuilding. Only the deployment ZIP is for the cloud administrator. The GitHub source archive includes development tools.

The SHA-256 digest for the packaged DEV build is `86d318e5a807c2c54ccf24fa8a47b9fd0cea0085ef8b5855b1ef9788508f2135`. Different compression libraries may produce different ZIP bytes. Compare the extracted files to the release source when verifying a rebuild.

## Offline checks

```sh
php tests/larissa-preflight.php dist/larissa_v0.2.0
php tests/verify.php dist/larissa_v0.2.0 target
php tests/verify.php dist/larissa_v0.2.0 drift
php tests/verify.php dist/larissa_v0.2.0 unknown
```

The preflight checks packaging, configuration and PHP syntax. The test double simulates the host framework, a scalar database result, module settings and log operations. The three modes supply the target release, a different release and no release constant. The v0.1.0 fixture contains synthetic observations generated with a mock host. The tests exercise page guards, direct calls, AJAX and form submissions, legacy data, stale results, partial rechecks, storage failures, paging, settings, redaction and exports.

Each mode should print **149 assertions passed**. The DEV package was exercised on PHP 8.0–8.5 via local WebAssembly runtimes. These are offline tests of the module. The framework, database and access controls still require integration tests on DEV.

## Optional browser checks

With Playwright for Python and Chromium installed, generate disposable fixtures from the target case and run the browser suite. Use an isolated checkout. Fixture generation replaces the generated HTML and report files under `tests/`.

```sh
LARISSA_FIXTURES=1 php tests/verify.php dist/larissa_v0.2.0 target
python3 tests/dashboard.py tests dist/larissa_v0.2.0
```

Set `LARISSA_CHROMIUM` to the local Chromium executable if required. Browser requests are intercepted locally. The suite compares CSV and JSON output, checks four views at four viewport widths and exercises AJAX responses, form submission without a bridge, and disabled JavaScript.

## Integration on DEV

Follow the installation and first-run steps in [README.md](README.md). Review REDCap's native module security scan. Pay special attention to system-level enablement, ordinary user denial, native CSRF enforcement, JavaScript object initialization, log readback of a complete nine-check run, session expiry, and retention of prior evidence across a version switch. Test rollback before considering wider use.

For a future version, update the version, release date, documentation, checks, test expectations and archive file list together. Change the check library version when observation semantics change. Preserve old snapshot readers and verify historical expectations in every export format.
