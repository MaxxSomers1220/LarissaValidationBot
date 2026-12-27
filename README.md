# REDCap Validation and Verification

**Rigby’s Cloud · v0.7.2 · Validation evidence and change control**

Meet **LARISSA**, your slightly obsessive REDCap companion, dedicated to **L**ifecycle **A**ssurance for **R**EDCap **I**ntegrity, **S**ecurity and **S**ystem **A**ssessment. She checks the things you meant to check, questions the things you assumed were working, and provides evidence for those awkward moments when someone asks, “Did we actually test that?” Because while “it worked last time” is a comforting sentiment, it’s a terrible validation strategy. Or, as we like to say around Rigby’s Cloud… **L**et’s **A**ctually **R**eview **I**t before **S**omething **S**erious **A**rises. 😉

**DEV candidate for REDCap 17.3.5+, External Module Framework 17 and PHP 8.0+.** These are declared prerequisites. Use the PHP version supported by your REDCap release. No REDCap instance was involved in the offline tests. Run the host security scan and staging checks before relying on findings.

Larissa is a system-level External Module for one REDCap installation. Use it to run read-only checks, compare a release with its baseline and generate two primary outputs from retained evidence.

| Dashboard output | Use it to |
|---|---|
| **Full validation packet** | Review the master plan, installation, operational and performance qualification, traceability matrix, risk assessment, validation summary, change report and evidence appendix together. |
| **Change control report** | Compare the primary run with its original baseline. Separate technical regressions from changes to acceptance criteria, policy and evidence references. Trace earlier findings to owners, deviations and retests. |

All documents remain **For review**. The institution owns validation, risk acceptance, approval and release. See the [methodology](docs/methodology.md) and [validation model](docs/validation-model.md).

## First use in Control Center

Open **REDCap Validation and Verification**. Larissa reads the installed REDCap, PHP and module versions. When both site labels are already set, go straight to **Verify System**. Otherwise, complete setup on the dashboard.

1. Choose the missing environment from DEV, TEST, UAT, STAGING or PROD. The framework cannot reliably distinguish these stages.
2. Accept the suggested alias or enter a non-sensitive code. Larissa generates a random alias such as `Site-a2f81409bc` without using the server name. Existing labels stay fixed during setup.
3. Choose **Save and verify system**. Larissa saves only missing module labels, reads them back and runs verification. Simply opening the dashboard saves nothing.

**Cloned installation?** Change its labels in Larissa’s system settings before use. Identical labels on copies of a database can make unrelated evidence appear to belong to the same installation. Setup stops when it detects evidence under the proposed labels. Choose a new alias or, to reconnect a known installation deliberately, restore its original labels in module settings.

## Four actions in Control Center

1. **Verify System** runs the nine dashboard checks, ten module checks and 46 full-profile checks together. A single database probe supplies both views. Larissa retains the three runs and one packet, including the current local requirements if any. The 65 scoped results include repeated observations. Requirement coverage is reported separately.
2. **Validation Packet** opens the latest saved system assessment. Use the browser’s print dialog for US Letter or Save as PDF. A first capture can contain technical evidence alone. With no local criteria the assessment stays incomplete.
3. **Change Control** opens the same assessment at the baseline comparison. A first capture without a comparable run establishes a reference for later checks. No delta is inferred from missing history.
4. **History** shows the five latest system packets. Expand earlier entries to reopen reports or download JSON and CSV. For a retained packet outside the recent window, use its ID in **Validation Reports**.

The latest verification summary and both reports use the same saved packet. The change summary compares the full profile against its recorded baseline, which can predate the last run. Check the capture date and versions. Choose **Verify System** after a change to collect fresh evidence. Reprinting never runs checks.

Open **Advanced tools** for the nine individual dashboard checks and their history, verification profiles, requirement mapping and custom reports. Running an individual check leaves the latest system packet unchanged.

## Opening pages and printing

Previews open in the current tab. Use **Ctrl+P** or **⌘P** to print on US Letter or save as PDF. **Return to dashboard** takes you back without submitting the form again. The navigation bar is hidden on paper. JSON and CSV still download directly.

If a page is blank, reopen the module from Control Center after signing in again. Try **Validation Reports** from the Control Center menu and from **Advanced tools**. If a page still fails, record the button or menu name, HTTP status and time for your local administrator. A request blocked before Larissa loads may have no module message. Keep URLs, tokens, evidence and server logs private. After a run, check **History** before retrying.

## Installation

Keep the existing `larissa` prefix for settings and log continuity. If you use a manifest pin, update it for this release. No database migration, log rewrite or project setup is required. See [migration and rollback](docs/validation-model.md#migration-and-rollback).

1. Confirm the destination is DEV, isolated from production. Export evidence before switching versions and keep the previous folder for rollback. For a new installation confirm the prefix larissa is available.
2. Use only the deployment ZIP. Extract the single folder to the local modules directory so that `modules/larissa_v0.7.2/config.json` sits beside `LarissaExternalModule.php`. Deploy the same files on each web node. The PHP process needs read access only. Keep tooling, development sources and archives outside the web root.
3. In **Control Center → External Modules → Manage** run Module Security Scanning and review findings before activation. Enable **REDCap Validation and Verification** at system level only. Leave project and all-project enablement off. The author email is a pilot placeholder.
4. Open **REDCap Validation and Verification** as a system administrator. No external service, project, credential, agent, scheduled task, shell access or PHP worker change is required. Administrator actions write only Larissa settings and evidence. The hosting framework may record normal access logs.

## System settings

Use Larissa’s system settings in Control Center to change existing labels or configure optional expectations. These settings affect Larissa only.

| Setting | Default | Effect |
|---|---|---|
| Environment and instance alias | Unspecified | System packets require both labels. Start an alias with a letter and use up to 24 letters, digits, underscores or hyphens. Both labels appear in evidence. |
| Expected REDCap release | Detect only | Set an independently agreed three-part version to warn on mismatches. The minimum supported version remains separate. No version is approved automatically. |
| Review interval | On change | Optionally repeat the dashboard review after 7, 30 or 90 days. No automatic execution. |
| Required PHP extensions | Observe only | Enter supported names separated by commas, such as curl, json. Missing required extensions produce a warning. Unavailable readings are Not Verified. |
| API and survey expectations | Observe only | Explicitly require Enabled or Disabled to evaluate a profile flag. These flags do not establish actual service availability. |
| Manifest SHA-256 | No independent reference | Supply the independently verified digest for this release to check packaged code. See below. |

Keep labels unique to the installation. Never enter hostnames, user names, credentials or identifying data.

## Verify the module

Open **Advanced tools → Verification profiles and baselines → Verify module**. This runs ten local checks independent of the dashboard review. A first run without earlier profile evidence normally leaves LAR-008 unverified.

For integrity checks LAR-004 and LAR-006, compare the receipt against an independently trusted release source. Enter the second digest (manifest.json, 64 hex digits only) in the module setting. The first digest covers the ZIP. The local reference is only as trustworthy as the administrators who can change the module setting. If a site already sets the optional server variable LARISSA_MANIFEST_SHA256, it takes precedence. Conflicting or malformed digests fail. Update pins for upgrades and restore them on rollback. Without a reference, agreeing bundled hashes remain Not Verified. Investigate mismatches independently before continuing. Runtime checks examine fixed paths. The development bundle also contains an offline verifier for extra files and symlinks.

## First DEV run

Verify the release pin before the first capture. Complete dashboard setup or choose **Verify System** on a configured site. Check the four entries in the native module log, open both reports and compare the packet IDs. Wait ten seconds, run again and verify the baseline reference. A first self-check can report missing prior history. If a save fails, review the two site settings and the module log before repeating the action. A label can be saved even if capture fails. Preserve partial evidence.

For individual dashboard and profile tests, open **Advanced tools**.

1. Run the dashboard release check. A readable release without a target displays **Observed**. A different target produces **Warning**. Restore the intended settings before capturing a baseline.
2. Wait five seconds, then run all nine dashboard checks. In **External Modules → View Logs**, reconcile the single verification run with its ID and operator on the dashboard. Under **Run history**, compare JSON, CSV and print view. Repeat for a profile and a self-check.
3. Test the authenticated AJAX action, standard form, CSRF enforcement, session expiry and ordinary-user denial on the actual DEV host. Include saved history and export URLs.

## What the nine checks cover

| Checks | Observations | Limits |
| --- | --- | --- |
| ENV-01 through ENV-03 | REDCap release, PHP version, time zone and UTC offset | Confirm patch approval, PHP support and clock synchronization separately. |
| EM-01 | Running module directory name | Check deployment consistency on each node separately. |
| DB-01 | One fixed `SELECT 1 AS probe` through the framework | No table access by the probe. It does not exercise writes, replication or failover. |
| WEB-01 | PHP's HTTPS signal | A TLS-terminating proxy may yield **Not Verified**. Check browser TLS and trusted proxy configuration separately. |
| WEB-02 through WEB-04 | PHP defaults for Secure and HttpOnly cookies and the error display setting | Inspect the actual browser cookie and local error handling separately. |

**Pass** applies to the stated criterion. **Warning** calls for review. **Fail** marks a definite mismatch. **Error** means the check could not complete. **Not Verified** indicates missing evidence. **Not Applicable** means a criterion does not apply. **Not run** marks a check absent from the selected snapshot. For separate service tests, see [the service checklist](docs/methodology.md#services-requiring-separate-verification).

## Automated tests and upgrade comparisons

Choose **Advanced tools → Verification profiles and baselines → Logic and functional tests → Run profile**. All fourteen checks also run in Operational qualification, Full verification, Pre-upgrade and Post-upgrade.

| Test group | Evidence produced |
|---|---|
| Branching logic | Larissa evaluates 18 synthetic inputs against six fixed dictionary rules in PHP. Each case has its own expected decision, including the total exactly at 100.00. |
| REDCap framework functions | The installed External Module Framework processes synthetic checkbox selections, valid and invalid integer inputs, nested HTML display values, field-name sanitization and integer-to-string conversion. |
| Evidence functions | Larissa exercises its own export and integrity checks, release status logic and upgrade comparisons. |

For an automatic upgrade comparison, capture a fresh **Verify System** packet before upgrading REDCap. Keep the same Larissa build and site labels, then run it again after upgrading. The latest compatible full profile in the recent window becomes the baseline. Repeat tests of that new release retain the earlier release as the reference when available. A fresh **Pre-upgrade** profile starts another comparison cycle. Compatible v0.7.0 full profiles remain eligible. Capture a fresh baseline when upgrading from an earlier library.

For a manually selected upgrade comparison, run **Pre-upgrade** and export the run with its 24-character ID. Use the same Larissa build for **Post-upgrade** and choose the full baseline. Rehearse once without changing the host. Both profiles cover 46 definitions, including four deferred services. The profile archive lists the latest 25 runs, including self-checks. **Find run** retrieves older retained IDs. Comparisons require matching site labels, library fingerprint and check revisions.

## Optional local criteria and custom reports

1. Set a distinct environment and alias before collecting evidence. In **Control Center → Validation Requirements**, save the plan, intended use and change reference. Add local criteria and risk rationale. The optional 15 examples are read-only and isolated from live evidence.
2. Map scoped checks or document a procedure with external evidence IDs. Use sanitized references. Never enter identifying information, credentials, URLs, file paths or research content. Keep signed records in institutional storage.
3. In **Validation Reports**, select the requirements revision, qualification scope and retained runs for one installation and REDCap release. Choose the primary run and optional baseline. Add an earlier library revision to compare criteria and earlier issues. Apply the selection.
4. Preview either primary report or an individual document. Operational Qualification shows executed tests even without requirement mappings. **Review priorities** highlights unresolved high-risk work, missing owners, omitted requirements and technical concerns. Only the primary source is compared against the baseline.
5. Choose **Save packet revision** to freeze the assessment and document IDs. Reopen it under **Packet history**. Export JSON and CSV for traceability and print on US Letter or use **Save as PDF**. Viewing, printing and exporting never execute checks or save a new revision.

### Reading the evidence

Each run has one document ID across formats. Read the scope, execution time, versions, expectation and limitations together. A raw Pass for detection or Not Applicable for an optional flag may display **Observed**. Configuration observations cannot demonstrate operational workflows. See [the methodology](docs/methodology.md) for status rules.

Use the scoped check ID when citing a result. The `requirement_key` identifies the original mapping point. Local requirement IDs remain independent. Shared technical facts can support multiple rows but cannot earn duplicate technical credit. A reviewed exact IQ mapping needs the same expected result as the retained verification and a supported Pass. Missing, conflicting or merely observed evidence leaves the criterion open.

A manual or documentary result from another change, scope, release or baseline remains visible. A historical Pass counts as **Not Verified**. Under **Review historical results**, record a retest or document why an unchanged reviewed pass applies to this scope. Reuse needs an external decision ID, reviewer role or code, date and rationale. Larissa cannot authenticate those entries.

## Evidence and access

- Only authenticated, system-level REDCap super users can use the module. All operations require the module to be enabled. Runs require a deliberate POST via the authenticated framework action or a standard form. Exports use POST. Native authentication and CSRF protections remain enabled. There are no public routes, project actions, background jobs or outbound service calls.
- Each source run writes one native module log entry and checks the saved snapshot before confirming success. The host can record a username, IP address and timestamp automatically. Larissa displays the recorded operator to authorized users when available. Exports omit username and IP. Exports still contain internal software versions and technical information. Handle them under local policy.
- The checks do not read or change research records. History uses the module log and reads the previous v0.1.0 history setting without rewriting it. Prior runs lack operator information. History availability depends on local log and setting retention. Use approved storage for evidence you need to keep.
- The dashboard compares site labels, REDCap, PHP, Larissa, the check library, the expected release and the review interval. A mismatch, an unknown REDCap build or elapsed interval calls for a new full run. Earlier results retain the expectations used when captured. Checks run on the node handling the request.
- The nine-check task list in **Advanced tools** combines the most recent full set with later individual rechecks in the same environment. It considers up to 25 recent native runs plus available legacy entries. If a baseline falls outside this window, run all nine again. Older native pages remain browsable. Change indicators compare the latest available observation for each check in that window.
- Use one operator at a time. Dashboard runs use a five-second cooldown and stale-form checks. Profiles use a ten-second cooldown. Verify System waits ten seconds after either type of run. Simultaneous requests can still race. Revision saves reject stale forms. Only one administrator should edit a site’s library or save packets at a time. Formal validation, approval, long-term archiving and tamper protection require separate processes.

## Development

The source checkout includes [build instructions, the mock environment and offline tests](BUILD.md), an [architecture guide](docs/architecture.md) and a [DEV checklist](docs/DEV-checklist.csv). The deployment ZIP contains only the module and administrator documentation.

## Scope and future work

Rehearse a change on DEV with the site’s QA team. Confirm authorization, local procedures, evidence reuse, native log retention, browser printing, retrieval and rollback on this build. Concurrent editing controls, bulk import and wider system inventory remain future work. Larissa does not automate project workflows, execute remote tests, take backups, trigger infrastructure snapshots or issue electronic signatures or compliance determinations.

## Troubleshooting and rollback

- If the Control Center link is missing, check folder nesting, case, read permissions, the selected version and framework support. Confirm all DEV nodes have identical files.
- For access or token errors, reopen the dashboard from Control Center in a fresh super-user session. Keep authentication and CSRF protections enabled.
- If evidence cannot be confirmed, review the native module log before retrying. A write may have succeeded before its confirmation failed. Do not share raw server logs, tokens or private data publicly.
- To roll back, export needed evidence and switch back to the prior installed version through module management, or disable Larissa. Verify the result on all DEV nodes. Remove only the inactive version's directory if needed. Older versions may not read the new evidence schema. Export first. Follow local retention procedures for stored logs and settings.

## Framework references

[Vanderbilt module requirements](https://github.com/vanderbilt-redcap/external-module-framework-docs/blob/main/requirements.md) · [Module pages](https://github.com/vanderbilt-redcap/external-module-framework-docs/blob/main/pages.md) · [Native logs](https://github.com/vanderbilt-redcap/external-module-framework-docs/blob/main/methods/logs.md) · [AJAX](https://github.com/vanderbilt-redcap/external-module-framework-docs/blob/main/ajax.md) · [Security](https://github.com/vanderbilt-redcap/external-module-framework-docs/blob/main/security.md)
