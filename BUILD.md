# Building and testing REDCap Validation and Verification v0.7.2

Run these commands from a source checkout outside the web root. Python 3.9+ and its standard library can build the archive. The offline PHP tests require PHP CLI 8.0+ with the tokenizer extension. No REDCap installation, credentials, database, Composer package or private data is needed for these tests.

## Package

```sh
python3 tools/package.py
python3 -m zipfile -l dist/larissa_v0.7.2.zip
python3 -m zipfile -e dist/larissa_v0.7.2.zip dist
```

Use a clean staging directory before extracting. The builder uses an explicit list of 47 runtime and documentation files plus a generated manifest. The entry class, profile library and packet renderer must declare the same version. The builder fixes ZIP timestamps, rejects symbolic links and verifies the contents. A different archive already at the output path must be moved before rebuilding. Only the deployment ZIP is for the cloud administrator. The GitHub source archive includes development tools.

## Profile simulation

Run `php -S 127.0.0.1:18087 -t mock` outside the web root. Open the loopback address and choose Healthy with Pre-upgrade. After ten seconds choose Failed upgrade with Post-upgrade and the previous baseline. Expect three regressions. Misconfigured exercises security warnings. Run `python3 smoke.py` with the mock idle to automate this workflow. No REDCap authentication is simulated here. Keep mock-data private and outside the deployment. Only the mock uses file storage.

For new profile checks update profiles/Library.php, mock/fixtures.php and tests/profiles.php. Increment CHECK_REVISIONS in profiles/Runs.php when evaluator or input semantics change. Keep revision history stable. Update the profile VERSION alongside the module version.

## Offline checks

```sh
php tests/traceability.php
php tests/reassessment.php
php tests/inspection.php
php tests/profiles.php
php tests/change-analysis.php
php tests/independent-qualification.php dist/larissa_v0.7.2
php tests/branching.php dist/larissa_v0.7.2
php tests/framework.php dist/larissa_v0.7.2
php tests/functions.php dist/larissa_v0.7.2
php tests/integrity.php
php tests/baselines.php dist/larissa_v0.7.2
python3 tests/release.py dist/larissa_v0.7.2
python3 tests/navigation.py dist/larissa_v0.7.2
php tests/larissa-preflight.php dist/larissa_v0.7.2
php tests/verify.php dist/larissa_v0.7.2 minimum
php tests/verify.php dist/larissa_v0.7.2 other
php tests/verify.php dist/larissa_v0.7.2 target
php tests/verify.php dist/larissa_v0.7.2 drift
php tests/verify.php dist/larissa_v0.7.2 unknown
```

The navigation test uses the Python standard library and a separate PHP CLI process per request. Set PHP_BINARY if PHP is outside PATH. It follows links, submits rendered forms with synthetic data and checks the response body and headers. It requires no web server.

The preflight checks packaging, configuration and PHP syntax. The test double simulates the host framework, a scalar database result, module settings and log operations. The five modes supply the declared minimum, a separate sample version, two adjacent patch versions and an unavailable release. To check local version bounds append the installed numeric x.y.z release to the preflight command. Omission skips only the REDCap version comparison. The v0.1.0 fixture contains synthetic observations generated with a mock host. The tests exercise page guards, direct calls, AJAX and form submissions, legacy data, stale results, partial rechecks, storage failures, paging, settings, redaction and exports.

Local tests used PHP CLI 8.4 on Linux. They cannot establish live framework compatibility. The verify.php suite includes portability.php, foundation.php, validation.php and qualification.php. It checks all three report formats, document identity, mapping keys and the separation of observations from policy results. The mock deliberately requires curl and enabled API and survey flags. Real sites default to observation only. Regenerate the check catalogue with `php tools/catalogue.php > docs/test-catalogue.md`.

## Logic and functional testing

The fixed branching cases in `tests/fixtures/branching-v1.csv` are the source-plan expectations extracted from Larissa Test v1. The CLI test compares the packaged procedures to those expressions and exercises isolated mutations. Update the fixture, evaluator revision and expected cases together when an intentional change is reviewed. The framework tests use test doubles, including invalid outputs and redacted exceptions. The HTTP simulation has no framework, so its five native method checks are Not Verified.

The host suite includes `tests/system.php` and `tests/qualification.php`. The separate [independent challenge](docs/independent-qualification.md) uses the actual ten-second cooldown and checks both automatic outputs. To render an offline example with a deliberately simulated checkbox regression, create a new output directory and run:

    mkdir -p /tmp/larissa-oq /tmp/larissa-system
    LARISSA_OQ_PREVIEW=/tmp/larissa-oq LARISSA_SYSTEM_PREVIEW=/tmp/larissa-system php tests/verify.php dist/larissa_v0.7.2 target

Open `OQ.html` and `CHG.html`. The baseline passes all fourteen checks. Only the simulated framework checkbox check changes to Fail. The expected branching result at exactly 100.00 stays visible. The deployment ZIP omits the fixture and test doubles.

## Offline packet and print checks

Generate the fictional DEV / DemoLab scenario outside the web root. The first command creates a complete packet and individual HTML previews along with JSON and CSV. Open `packet.html` locally. The stress case uses 51 mappings and long multiline entries. The separate change rehearsal shows a historical pass, an open failure and a documented reuse decision.

```sh
php tools/preview.php /tmp/larissa-preview
php tests/print-stress.php > /tmp/larissa-preview/stress.html
php tools/rehearsal.php /tmp/larissa-rehearsal
php tests/print-change.php > /tmp/larissa-preview/change.html
python3 tests/print_layout.py /tmp/larissa-preview --qualification /tmp/larissa-oq --system /tmp/larissa-system --stress /tmp/larissa-preview/stress.html --change /tmp/larissa-preview/change.html --rehearsal /tmp/larissa-rehearsal
```

Only the optional geometry test needs WeasyPrint 70, PyMuPDF and DejaVu Sans. It renders local HTML in memory, checks page size, headers, footers, clipping and word overlap, and verifies that the long entries survive page breaks. The deployment uses browser printing. Check the actual supported browsers on DEV.

The [upgrade rehearsal](docs/inspection-rehearsal.md) exercises a separate six-requirement case with earlier issues and controlled reuse. Repeating it produces identical HTML, JSON and CSV outputs on the same version.

The original offline scenario has 15 illustrative requirements, nine simulated current dashboard checks, eight passes, one Not Verified and six local requirements Not Run. The VSR must say validation evidence remains incomplete. The versioned example in the module has no executed results.

## Historical evidence

Use a trusted copy of the extracted v0.3.4, v0.3.5, v0.3.6, v0.4.0, v0.4.1, v0.5.0, v0.6.0, v0.6.1, v0.7.0 or v0.7.1 module and the current package. The following test uses synthetic evidence in two isolated PHP processes, without a REDCap instance. It checks both log readers, the original target, versions, digest and all three export formats. Do not supply institutional logs or data.

    php tests/upgrade.php capture /path/to/larissa_v0.3.5 | php tests/upgrade.php verify dist/larissa_v0.7.2

Test the seven releases with saved-packet support independently. The test checks historical JSON and CSV bytes, printable text, disclosure of unknown legacy context, fresh document IDs, and selective reuse of one reviewed pass. Enable pipeline failure propagation in the shell.

    php tests/packet-upgrade.php capture /path/to/larissa_v0.4.0 | php tests/packet-upgrade.php verify dist/larissa_v0.7.2
    php tests/packet-upgrade.php capture /path/to/larissa_v0.4.1 | php tests/packet-upgrade.php verify dist/larissa_v0.7.2
    php tests/packet-upgrade.php capture /path/to/larissa_v0.5.0 | php tests/packet-upgrade.php verify dist/larissa_v0.7.2
    php tests/packet-upgrade.php capture /path/to/larissa_v0.6.0 | php tests/packet-upgrade.php verify dist/larissa_v0.7.2
    php tests/packet-upgrade.php capture /path/to/larissa_v0.6.1 | php tests/packet-upgrade.php verify dist/larissa_v0.7.2
    php tests/packet-upgrade.php capture /path/to/larissa_v0.7.0 | php tests/packet-upgrade.php verify dist/larissa_v0.7.2
    php tests/packet-upgrade.php capture /path/to/larissa_v0.7.1 | php tests/packet-upgrade.php verify dist/larissa_v0.7.2

The setup and activity tests in `tests/verify.php` exercise the actual protected form fields, setting write failures, site collisions, missing labels, historical exports and six-packet history. Use the two extracted builds to test saved automatic packets and baseline continuity across the UI upgrade.

    php tests/system-upgrade.php /path/to/larissa_v0.7.0 capture | php tests/system-upgrade.php dist/larissa_v0.7.2 verify
    php tests/system-upgrade.php /path/to/larissa_v0.7.1 capture | php tests/system-upgrade.php dist/larissa_v0.7.2 verify

## Offline performance comparison

Run the same harness against two trusted, extracted packages on the same machine. Each command loads PHP code from the supplied directory. Keep it outside the web root.

    php tools/benchmark.php dist/larissa_v0.7.1
    php tools/benchmark.php dist/larissa_v0.7.2

The CLI harness uses the isolated host in tests/host.php. It seeds 25 dashboard and 26 full profile logs plus 100 requirements, with the original baseline just outside the profile window. Each workload has a warm-up and 11 measurements. It checks that reading reports causes no new probes or writes. Timing is a local median. Peak memory is the additional PHP allocation above the warm request starting level, available on PHP 8.2+. Compare log reads and response sizes as well as timings. CSV is measured from an assembled packet. These measurements exclude real REDCap, database latency and browser rendering.

## Optional browser checks

With Playwright for Python and Chromium installed, generate disposable fixtures from the target case and run the browser suite. Use an isolated checkout. Fixture generation replaces the generated HTML and report files under `tests/`.

```sh
LARISSA_FIXTURES=1 php tests/verify.php dist/larissa_v0.7.2 target
python3 tests/dashboard.py tests dist/larissa_v0.7.2
```

Set `LARISSA_CHROMIUM` to the local Chromium executable if required. Browser requests are intercepted locally. The suite compares CSV and JSON output, checks four views at four viewport widths and exercises AJAX responses, form submission without a bridge, and disabled JavaScript.

## Integration on DEV

Follow the installation and first-run steps in [README.md](README.md). Review REDCap's native module security scan. Pay special attention to system-level enablement, ordinary user denial, native CSRF enforcement, JavaScript object initialization, log readback of a complete nine-check run, session expiry, and retention of prior evidence across a version switch. Test rollback before considering wider use.

For a future version, update the version, release date, documentation, checks, test expectations and archive file list together. Change the check library version when observation semantics change. Preserve old snapshot readers and verify historical expectations in every export format.

## Integrity and governance

The build emits a detached .sha256 receipt. Its first line identifies the ZIP and its second line identifies the manifest. Obtain the second digest through a trusted release channel. With trusted tools outside the installation, run:

    python3 tools/verify_release.py dist/larissa_v0.7.2 "$LARISSA_MANIFEST_SHA256"

The negative test suite derives a local test pin for fixtures only. Follow [the release checklist](docs/release-checklist.md), [security guidance](SECURITY.md) and [contribution guidance](CONTRIBUTING.md).
