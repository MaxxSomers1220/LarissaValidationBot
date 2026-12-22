# Larissa 0.3.1 · Rigby’s Cloud

Meet **LARISSA**, your slightly obsessive REDCap companion, dedicated to **L**ifecycle **A**ssurance for **R**EDCap **I**ntegrity, **S**ecurity and **S**ystem **A**ssessment. She checks the things you meant to check, questions the things you assumed were working, and provides evidence for those awkward moments when someone asks, “Did we actually test that?” Because while “it worked last time” is a comforting sentiment, it’s a terrible validation strategy. Or, as we like to say around Rigby’s Cloud… **L**et’s **A**ctually **R**eview **I**t before **S**omething **S**erious **A**rises. 😉

Staging candidate for PHP 8.1+ and REDCap External Modules framework 12. Tested with PHP 8.4 CLI and a local simulator only. No live REDCap compatibility claim. Automated findings do not constitute formal approval, qualification or compliance.

## Try the upgrade workflow locally

Unzip the development bundle outside any web root. From its root run:

    php tests.php
    php -S 127.0.0.1:18087 -t mock

Open http://127.0.0.1:18087 on that machine. The mock has no login. Keep it on loopback with only mock/ served. On Linux the simulator creates a private mock-data directory next to mock/. Do not deploy mock files. For an automated smoke test run python3 smoke.py in a second terminal with the mock idle for ten seconds. This adds two simulated runs.

1. Select Healthy and Pre-upgrade with No baseline. Run profile and note the run ID.
2. Wait ten seconds. Choose Failed upgrade and Post-upgrade. Under Compare with select the earlier healthy run. Run profile.
3. Filter by Regression. Expect database failure, disabled API configuration and missing curl. The version change is informational. Four deferred checks remain Not Verified.
4. Expand a result for previous and current evidence. Select the saved run under Evidence archive and download any format. Filters affect display only. Open HTML in a browser to print or save as PDF.
5. Try Misconfigured with Security review and the original baseline. Review cookies, transport and error display. Reopen the mock in another session to verify persistence.

The scenario selector controls the next simulation. The archived run heading identifies the saved scenario. example.html, example.csv and example.json are synthetic samples from php tests.php --sample.

## REDCap staging checklist

1. Save any existing session reports before switching versions. Keep the original package for rollback. No historical migration is attempted.
2. Unzip the module package under the REDCap modules directory. Check for modules/larissa_v0.3.1/config.json with no extra directory level. Enable or upgrade Larissa under Control Center → External Modules. No project enablement, API keys or schema changes. Use HTTPS and disable PHP error display.
3. Default storage is ten snapshots per administrator session. For persistent shared history configure LARISSA_EVIDENCE_DIR in the PHP worker environment before loading the page. Use a dedicated empty absolute directory per REDCap instance on local Linux storage outside all served paths, owned by the PHP worker with mode 0700. Never reuse mock storage. Restrict backups and avoid symlinks. PHP-FPM may require explicit environment forwarding. Confirm the header shows Persistent history. Keep session mode if this cannot be provisioned.
4. Verify that logged-out and non-admin requests cannot view, execute or export, including direct URLs. Confirm SUPER_USER and the active session are supplied by the host. Confirm POST handling and that exports contain no surrounding REDCap page markup. Stop rollout on any discrepancy.
5. Run Quick health. Confirm REDCAP_VERSION, db_result and fixed SELECT 1 through the module query API. Compare flags, authentication label, proxy termination and PHP settings with known staging configuration. Check logs for warnings. Record REDCap, framework and PHP versions and discrepancies locally.
6. Repeat the upgrade workflow on staging using known configurations and an independently managed upgrade. Check an earlier report in a fresh admin session when persistence is enabled. Compare run IDs and hashes across exports. Verify no project changes occurred. To roll back disable 0.3.1 and select or reinstall 0.3.0 following local module management procedures. Preserve the evidence directory separately.

## Scope and interpretation

Quick health covers version, database, HTTPS and framework. Full, pre- and post-upgrade share 32 checks. Post-upgrade requires a complete reference. Security covers authentication, transport, session and PHP directives. Installation covers environment, framework and extension inventory. Operational covers local clock, database, HTTPS and service indicators. Individual Run buttons use the selected comparison reference. The baseline is chosen for each run. Its ID and prior observations are embedded even when the original ages out.

Pass means the stated observation matched. Warning calls for policy review, including optional PHP extensions. Fail means a definite mismatch. Error suppresses exception text. Not Verified covers unavailable evidence. Not Applicable is reserved for proven exclusions. Comparison ranks Pass, Warning and Fail in increasing severity. Other transitions are identified separately. The clock compares timezone only. Outside-scope IDs are reported separately. Timestamps are UTC except local clock evidence. Durations measure evaluation after environment capture.

The only database operation in Larissa checks is a fixed SELECT 1. No project reads, participant data, arbitrary queries, external probes, credentials, mail, scheduled tasks or research changes. API and survey flags depend on version-specific globals. Unknown authentication labels are suppressed. Configuration does not prove enforcement. API reachability, repository, jobs and email remain deferred. Local TLS indicators may be obscured by proxies. Database outages may prevent REDCap itself loading.

## Storage and troubleshooting

POST requires a session nonce and registered actions. Ten-second cooldown per repository. Session mode relies on session locking. File mode uses a nonblocking exclusive lock and same-directory atomic replacement. Maximum 50 snapshots shared by authorized administrators. Export before rollover. No automatic permanent archive, attribution, electronic signature, tamper-proof audit trail or multi-node coordination. Protect system metadata as internal evidence. The SHA-256 covers the snapshot using PHP default json_encode ordering without sha256. It detects accidental changes to a stored run, cannot authenticate the author or detect deletion, and differs from a file checksum.

403 indicates missing privileges or stale nonce. Reload through Control Center. For 503 verify active session, lock contention, private directory mode, free space and PHP permissions. If corruption is suspected preserve the files and restore from a trusted backup. Never edit hashes to bypass a failure. For unknown flags verify version mappings before extending the allowlist. No host-native persistent adapter, remote interface or live validation has been verified.

## Extend

Library.php defines stable IDs, input keys, names, categories, objectives, methods, expectations, limitations and evaluators. Append new extension entries without reordering IDs. Capture only normalized safe booleans or allowlisted labels. Use closures for costly reads. Return a status and safe observation, or null for unavailable evidence. Never emit exception details, raw settings or spreadsheet formulas. Update scope in Runs.php, fixtures and tests, including failures and unavailable states. Bump VERSION. Store.php separates storage from execution. Console.php handles access after admin.php, presentation and POST dispatch. Report.php regenerates reports from snapshots. Future work includes REDCap-native persistence evaluation, configurable retention, attribution subject to privacy review and compatibility testing.

## 0.3.1 staging notes

Start with session storage. Confirm registration in Control Center, verify Installation details and compare Quick health with Configuration Check. Confirm POST and download behavior under host CSRF protection. Never disable host protections to make a test pass. Check the installed External Module documentation for local version support. A host stub checks our PHP guard only. Run php host-test.php admin and php host-test.php user from the development bundle.

Use a fresh Pre-upgrade run before comparing. Earlier snapshots retained in storage can be exported but lack the required fingerprint. The fingerprint covers library definitions, evaluator availability and revisions. Increment CHECK_REVISIONS in Runs.php whenever a check's behavior changes, including input mapping. Code changes are not automatically detected. Keep each repository dedicated to a single installation. An environment label distinguishes simulation from live runs but does not identify individual REDCap installations.
