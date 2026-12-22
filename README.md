# Larissa · v0.3.3

## Verify Larissa before checking REDCap

In Control Center open Larissa → Verification profiles and baselines → **Verify Larissa**. This runs ten local checks covering release identity, host prerequisites, required files, release hashes, configuration, library hashes, profile log access, historical digests, administrator context and report rendering. Expand each result or download the report. This action does not replace a full review or baseline.

Use the separately trusted SHA-256 of manifest.json as the optional PHP worker environment variable LARISSA_MANIFEST_SHA256. Use the second digest from the authenticated release receipt, never the ZIP digest. Update the pin on each node during upgrades and restore the previous pin on rollback. Without it, matching bundled hashes are Not Verified. An unexpected mismatch requires an independent offline check before continuing. The runtime checks fixed files only. The source bundle includes an offline verifier that also rejects unexpected files and symlinks.

The latest 25 profile runs include self-checks. Empty history leaves LAR-008 unverified. Unreadable or corrupt logs block the view before the check can run. The source bundle includes a test catalogue, validation strategy, risk assessment and release checklist under docs/. Live REDCap testing is pending.

Larissa gives REDCap super users nine on-demand environment checks in Control Center. Each run records its own observations, expectations and limitations. The dashboard flags changes that call for a new full run.

This DEV pilot targets REDCap **17.3.34**, External Module Framework **17** and PHP **8.0+**. Use a PHP version supported by the host installation. The target is a comparison setting. It does not prevent installation on another instance. No external service, API token, Composer dependency, test project or scheduled task is required.

Meet **LARISSA**, your slightly obsessive REDCap companion, dedicated to **L**ifecycle **A**ssurance for **R**EDCap **I**ntegrity, **S**ecurity and **S**ystem **A**ssessment. She checks the things you meant to check, questions the things you assumed were working, and provides evidence for those awkward moments when someone asks, “Did we actually test that?” Because while “it worked last time” is a comforting sentiment, it’s a terrible validation strategy. Or, as we like to say around Rigby’s Cloud… **L**et’s **A**ctually **R**eview **I**t before **S**omething **S**erious **A**rises. 😉

## Verification profiles and baselines

The deployment requires REDCap 17.3.5 or later with framework 17. Confirm compatibility against the installed documentation. Local tests use doubles. This is a DEV candidate.

Open **Verification profiles and baselines** on the review dashboard. Both views use the same Control Center access checks, framework URLs and native CSRF protection. The nine-check dashboard owns review reminders and previous review history. The profiles view uses its own log event and shows the latest 25 profile runs. IDs are scoped to each library. A profile run cannot satisfy a dashboard review reminder.

1. Select Pre-upgrade for a fresh baseline. Full verification, Pre-upgrade and Post-upgrade cover 32 definitions. Four deferred checks report Not Verified. Quick health, Security review, Installation qualification and Operational qualification cover smaller subsets. Qualification labels describe scope only.
2. Wait ten seconds, select Post-upgrade and choose the full reference under Compare with. Test without changing the host first. Examine changes, unavailable checks and regressions. The clock comparison ignores normal passage of time.
3. Download the selected profile as JSON, CSV or printable HTML. Check baseline ID, previous observations and library fingerprint. Export before the 25-run window expires. Optional extensions may generate warnings. API and survey flags are version-dependent. Service reachability, file access, job execution and email delivery remain untested.
4. Confirm under real REDCap that invalid tokens fail, context checks deny ordinary users, downloads have no surrounding markup and stored profile evidence reads back intact. Never bypass host checks. The module performs read-only probes and writes only its own evidence via the framework.

The profile SHA-256 detects accidental changes, without proving authorship. Comparisons require matching definition fingerprints and revisions. Earlier standalone v0.3.x session and JSON snapshots are not imported. Export those before switching. Native v0.2.0 review logs use the existing reader. Retain the previous module folder for rollback.

## Installation and upgrade

1. Confirm the destination is DEV and its module directory is isolated from production. For a first installation, check that the prefix `larissa` is available. For an upgrade, export any v0.1.0 evidence you need to retain.
2. Extract the deployment ZIP in staging. Copy the single `larissa_v0.3.3` folder intact to `<redcap-root>/modules/` on all DEV web nodes or their shared module volume. The `modules` and `redcap_v17.3.34` directories sit side by side in the standard layout. If your site uses a custom module location, use that configured location. Verify `modules/larissa_v0.3.3/config.json` with `LarissaExternalModule.php` alongside it. Keep any `larissa_v0.1.0` folder separate for rollback.
3. Use the site's deployment owner and a group or ACL that allows the web/PHP process to traverse directories and read files. For a new directory on Unix, modes 0750 for directories and 0640 for files work when the service account has group access. The web process needs no write access to the code. Preserve the site's protections against direct web access to module source files.
4. In **Control Center → External Modules → Manage**, run **Module Security Scanning** and review findings before activation. Enable or switch to Larissa 0.3.3 at the system level only. Leave project and all-project enablement off. The author email is a placeholder for this pilot.
5. Open **Larissa** in Control Center as a super user. The default target is 17.3.34. An optional system setting accepts another three-part numeric version. Choose a review interval of 7, 30 or 90 days to add age-based revalidation. The default leaves age-based reminders off.

For a source checkout, run `python3 tools/package.py` from the repository root to produce the deployment ZIP. Build and test details are in `BUILD.md` in the source repository. Keep the repository checkout, tooling, GitHub source archive, test files and ZIPs outside the web root.

## First DEV run

1. Confirm that opening the dashboard creates no verification run. Expand **Quick guide**. Select **Run** beside **REDCap release** and compare the observation to your intended build. Investigate any unexpected version before continuing.
2. Wait five seconds. Select **Run all 9 checks**. In **External Modules → View Logs**, confirm a single `Larissa verification run` entry for that action. Compare the run ID and operator with the dashboard. Expand a row for its method and limits. Resolve open tasks and use **Recheck** for individual observations.
3. Open **Run history**. Check the previous entry and compare its ID and values across JSON, CSV and Print view. Refreshing, selecting and exporting must leave the run count unchanged. If upgrading, confirm older v0.1.0 observations still carry the original version and expectations wherever that history is available.
4. Test a different review interval, confirm the dashboard calls for revalidation, and restore the intended setting. Perform a full run with the final settings. A single recheck alone cannot establish a full baseline.
5. Verify the authenticated AJAX action and standard form path, including native CSRF and session expiry. Confirm an ordinary test account cannot access the dashboard, history, run or export actions, including through a saved URL. Check this on the actual DEV host before relying on the results.

## What the nine checks cover

| Checks | Observations | Limits |
| --- | --- | --- |
| ENV-01 through ENV-03 | REDCap release, PHP version, time zone and UTC offset | Confirm patch approval, PHP support and clock synchronization separately. |
| EM-01 | Running module directory name | Check deployment consistency on each node separately. |
| DB-01 | One fixed `SELECT 1 AS probe` through the framework | No table access by the probe. It does not exercise writes, replication or failover. |
| WEB-01 | PHP's HTTPS signal | A TLS-terminating proxy may yield **Not Verified**. Check browser TLS and trusted proxy configuration separately. |
| WEB-02 through WEB-04 | PHP defaults for Secure and HttpOnly cookies and the error display setting | Inspect the actual browser cookie and local error handling separately. |

**Pass** applies to the stated observation. **Warning** calls for review. **Fail** marks a definite mismatch. **Error** means the check could not complete. **Not Verified** indicates missing evidence. **Not run** marks a check absent from the selected snapshot. Separate service checks for API, email, cron, storage, surveys and authentication are listed for manual follow-up.

## Evidence and access

- Only authenticated, system-level REDCap super users can use the module. All operations require the module to be enabled. Runs require a deliberate POST via the authenticated framework action or a standard form. Exports use POST. Native authentication and CSRF protections remain enabled. There are no public routes, project actions, background jobs or outbound service calls.
- Each new run writes one native module log entry and checks the saved snapshot before confirming success. The host can record a username, IP address and timestamp automatically. Larissa displays the recorded operator to authorized users when available. Exports omit username and IP. Exports still contain internal software versions and technical information. Handle them under local policy.
- The checks do not read or change research records. History uses the module log and reads the previous v0.1.0 history setting without rewriting it. Prior runs lack operator information. History availability depends on local log and setting retention. Use approved storage for evidence you need to keep.
- The dashboard compares REDCap, PHP, Larissa, the check library, the expected release and the review interval. A mismatch, an unknown REDCap build or elapsed interval calls for a new full run. Earlier results retain the expectations used when captured. Checks run on the node handling the request.
- The current task list combines the most recent full set with later individual rechecks in the same environment. It considers up to 25 recent native runs plus available legacy entries. If a baseline falls outside this window, run all nine again. Older native pages remain browsable. Change indicators compare the latest available observation for each check in that window.
- Use one operator at a time. A five-second delay and stale-form checks reduce duplicate submissions. Simultaneous requests can still race. This pilot provides technical observations only. Formal validation, approval, long-term archiving and tamper protection require separate processes.

## Troubleshooting and rollback

- If Larissa is missing, check folder nesting, case, read permissions, the selected version and framework support. Confirm all DEV nodes have identical files.
- For access or token errors, reopen the dashboard from Control Center in a fresh super-user session. Keep authentication and CSRF protections enabled.
- If evidence cannot be confirmed, review the native module log before retrying. A write may have succeeded before its confirmation failed. Do not share raw server logs, tokens or private data publicly.
- To roll back, export needed evidence and switch back to the prior installed version through module management, or disable Larissa. Verify the result on all DEV nodes. Remove only the inactive version's directory if needed. v0.1.0 reads its own legacy history only. Follow local retention procedures for stored logs and settings.

## Framework references

[Vanderbilt module requirements](https://github.com/vanderbilt-redcap/external-module-framework-docs/blob/main/requirements.md) · [Module pages](https://github.com/vanderbilt-redcap/external-module-framework-docs/blob/main/pages.md) · [Native logs](https://github.com/vanderbilt-redcap/external-module-framework-docs/blob/main/methods/logs.md) · [AJAX](https://github.com/vanderbilt-redcap/external-module-framework-docs/blob/main/ajax.md) · [Security](https://github.com/vanderbilt-redcap/external-module-framework-docs/blob/main/security.md)
