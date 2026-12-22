# Larissa · v0.3.4

Meet **LARISSA**, your slightly obsessive REDCap companion, dedicated to **L**ifecycle **A**ssurance for **R**EDCap **I**ntegrity, **S**ecurity and **S**ystem **A**ssessment. She checks the things you meant to check, questions the things you assumed were working, and provides evidence for those awkward moments when someone asks, “Did we actually test that?” Because while “it worked last time” is a comforting sentiment, it’s a terrible validation strategy. Or, as we like to say around Rigby’s Cloud… **L**et’s **A**ctually **R**eview **I**t before **S**omething **S**erious **A**rises. 😉

**DEV candidate for REDCap 17.3.5+, External Module Framework 17 and PHP 8.0+.** These are declared prerequisites. Use the PHP version supported by your REDCap release. No REDCap instance was involved in the offline tests. Run the host security scan and staging checks before relying on findings.

## Installation

1. Confirm the destination is DEV, isolated from production. Export evidence before switching versions and keep the previous folder for rollback. For a new installation confirm the prefix larissa is available.
2. Use only the deployment ZIP. Extract the single folder to the local modules directory so that `modules/larissa_v0.3.4/config.json` sits beside `LarissaExternalModule.php`. Deploy the same files on each web node. The PHP process needs read access only. Keep tooling, development sources and archives outside the web root.
3. In **Control Center → External Modules → Manage** run Module Security Scanning and review findings before activation. Enable Larissa at system level only. Leave project and all-project enablement off. The author email is a pilot placeholder.
4. Open **Larissa** as a system administrator. No external service, project, credential, agent, scheduled task, shell access or PHP worker change is required. Administrator actions write only Larissa settings and evidence. The hosting framework may record normal access logs.

## Optional settings

All fields can stay blank on first use. Configure through Larissa’s system settings in Control Center. These settings affect Larissa only.

| Setting | Default | Effect |
|---|---|---|
| Environment and instance alias | Unspecified | Use DEV, TEST, UAT, STAGING or PROD and an optional non-sensitive code such as NorthLab. Start with a letter and use up to 24 letters, digits, underscores or hyphens. Both appear in evidence. |
| Expected REDCap release | Detect only | Set an independently agreed three-part version to warn on mismatches. The minimum supported version remains separate. No version is approved automatically. |
| Review interval | On change | Optionally repeat the dashboard review after 7, 30 or 90 days. No automatic execution. |
| Required PHP extensions | Observe only | Enter supported names separated by commas, such as curl, json. Missing required extensions produce a warning. Unavailable readings are Not Verified. |
| API and survey expectations | Observe only | Explicitly require Enabled or Disabled to evaluate a profile flag. These flags do not establish actual service availability. |
| Manifest SHA-256 | No independent reference | Supply the independently verified digest for this release to check packaged code. See below. |

Use a distinct environment and alias before capturing baselines. After cloning a database change these labels before running Larissa. They are local operator labels, not authenticated host identifiers. Two copies with identical settings cannot be distinguished. Never enter hostnames, user names, credentials or identifying data.

## Verify Larissa

Open **Verification profiles and baselines → Verify Larissa**. This runs ten local checks independent of the dashboard review. A first run without earlier profile evidence normally leaves LAR-008 unverified.

For integrity checks LAR-004 and LAR-006, compare the receipt against an independently trusted release source. Enter the second digest (manifest.json, 64 hex digits only) in the module setting. The first digest covers the ZIP. The local reference is only as trustworthy as the administrators who can change the module setting. If a site already sets the optional server variable LARISSA_MANIFEST_SHA256, it takes precedence. Conflicting or malformed digests fail. Update pins for upgrades and restore them on rollback. Without a reference, agreeing bundled hashes remain Not Verified. Investigate mismatches independently before continuing. Runtime checks examine fixed paths. The development bundle also contains an offline verifier for extra files and symlinks.

## Profiles and upgrade comparisons

1. Open **Verification profiles and baselines**. Full verification, Pre-upgrade and Post-upgrade each cover 32 definitions. Four deferred services remain Not Verified. The other four profiles cover smaller subsets. Qualification labels describe scope only.
2. Run Pre-upgrade and export the run. Keep its 24-character ID. After the ten-second cooldown select Post-upgrade with that full baseline. First compare without changing the host. A changed policy is shown separately from a regression. Previous expectations are preserved.
3. The profile archive lists the latest 25 runs, including self-checks. Use **Find run** to retrieve a retained profile by ID. Comparisons require matching site labels, library fingerprint and revisions. Record a fresh baseline for v0.3.4. Existing v0.3.2 and v0.3.3 log entries remain exportable under local retention. Expired logs cannot be recovered by ID. Earlier standalone file or session histories are not imported.
4. Export JSON, CSV and printable HTML. Observed is a presentation label. A detected version without a target has a successful detection status and no policy verdict. Optional extensions and services have Not Applicable policy status when observed. Unavailable signals remain Not Verified. Scoped IDs distinguish review, profile and self checks. Shared fact names identify equivalent readings across the two libraries.
5. The separate nine-check dashboard controls review reminders. Profile runs do not complete a dashboard review. If recent evidence fails validation, new runs in the affected view pause. Intact entries can still be exported while available. Preserve the native logs and escalate for review. Never edit historical evidence to bypass a check.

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
- The dashboard compares site labels, REDCap, PHP, Larissa, the check library, the expected release and the review interval. A mismatch, an unknown REDCap build or elapsed interval calls for a new full run. Earlier results retain the expectations used when captured. Checks run on the node handling the request.
- The current task list combines the most recent full set with later individual rechecks in the same environment. It considers up to 25 recent native runs plus available legacy entries. If a baseline falls outside this window, run all nine again. Older native pages remain browsable. Change indicators compare the latest available observation for each check in that window.
- Use one operator at a time. Dashboard runs use a five-second cooldown and stale-form checks. Profile runs use a separate ten-second cooldown. Simultaneous requests can still race. This pilot provides technical observations only. Formal validation, approval, long-term archiving and tamper protection require separate processes.

## Troubleshooting and rollback

- If Larissa is missing, check folder nesting, case, read permissions, the selected version and framework support. Confirm all DEV nodes have identical files.
- For access or token errors, reopen the dashboard from Control Center in a fresh super-user session. Keep authentication and CSRF protections enabled.
- If evidence cannot be confirmed, review the native module log before retrying. A write may have succeeded before its confirmation failed. Do not share raw server logs, tokens or private data publicly.
- To roll back, export needed evidence and switch back to the prior installed version through module management, or disable Larissa. Verify the result on all DEV nodes. Remove only the inactive version's directory if needed. Older versions may not read the new evidence schema. Export first. Follow local retention procedures for stored logs and settings.

## Framework references

[Vanderbilt module requirements](https://github.com/vanderbilt-redcap/external-module-framework-docs/blob/main/requirements.md) · [Module pages](https://github.com/vanderbilt-redcap/external-module-framework-docs/blob/main/pages.md) · [Native logs](https://github.com/vanderbilt-redcap/external-module-framework-docs/blob/main/methods/logs.md) · [AJAX](https://github.com/vanderbilt-redcap/external-module-framework-docs/blob/main/ajax.md) · [Security](https://github.com/vanderbilt-redcap/external-module-framework-docs/blob/main/security.md)
