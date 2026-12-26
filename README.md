# REDCap Validation and Verification

**Rigby’s Cloud · v0.6.0 · Automated logic and functional testing**

Meet **LARISSA**, your slightly obsessive REDCap companion, dedicated to **L**ifecycle **A**ssurance for **R**EDCap **I**ntegrity, **S**ecurity and **S**ystem **A**ssessment. She checks the things you meant to check, questions the things you assumed were working, and provides evidence for those awkward moments when someone asks, “Did we actually test that?” Because while “it worked last time” is a comforting sentiment, it’s a terrible validation strategy. Or, as we like to say around Rigby’s Cloud… **L**et’s **A**ctually **R**eview **I**t before **S**omething **S**erious **A**rises. 😉

**DEV candidate for REDCap 17.3.5+, External Module Framework 17 and PHP 8.0+.** These are declared prerequisites. Use the PHP version supported by your REDCap release. No REDCap instance was involved in the offline tests. Run the host security scan and staging checks before relying on findings.

## What the module checks

Larissa is a system-level REDCap External Module. It checks its own installation, records read-only observations about one REDCap instance and compares selected results before and after a change. Everything runs locally. The site decides what needs testing, which evidence is sufficient and whether a change can proceed.

The [validation methodology](docs/methodology.md) explains how to choose tests by risk and distinguish **Automated observation**, **Automated verification**, **Manual verification** and **Documentary evidence**. Larissa runs the automated checks. The local team performs manual tests and documentary reviews. Authorized administrators can record their procedure, sanitized outcome and reference IDs. For example, identifying an authentication method leaves sign-in and sign-out behavior for a designated tester to verify.

## Run the automated tests in v0.6.0

1. Set the environment and a non-sensitive instance alias in module settings. In **Verification profiles and baselines**, choose **Logic and functional tests** and select **Run profile**. The twelve checks use fixed synthetic inputs. No project setup or case entry is needed.
2. In **Validation Reports**, select the retained profile and apply the selection. Open **Operational Qualification** for expected and actual outcomes, or **Full validation packet** for the complete record. The tests appear automatically, even with no local requirement mappings.
3. For change control, capture **Pre-upgrade** on this build before changing REDCap. Use the same Larissa build for **Post-upgrade**, select the baseline and run the profile. Choose the post-upgrade run as the primary profile in Validation Reports and open **Change control report**. The report uses its original baseline.

| Test group | Evidence produced |
|---|---|
| Branching logic | Larissa evaluates 18 synthetic inputs against six fixed dictionary rules in PHP. Each case has its own expected decision, including the total exactly at 100.00. |
| REDCap framework functions | The installed External Module Framework processes synthetic checkbox selections, valid and invalid integer inputs and nested HTML display values. |
| Evidence functions | Larissa exercises its own export and integrity checks, release status logic and upgrade comparisons. |

**Operational qualification**, **Full verification** and both upgrade profiles include all twelve checks. Each result covers its named rule or function. Workflow acceptance and requirements coverage remain separate. See the [methodology](docs/methodology.md) for interpretation.

## Reviewing earlier findings

Open **Validation Reports** and apply the current evidence, baseline and an earlier requirements revision. **Review priorities** identifies unresolved high-risk requirements, missing owners, incomplete documentation, findings outside the technical comparison and requirements omitted by the qualification filter. A passing subset can still need follow-up. Review questions never change the verification count.

The full packet and standalone change report now distinguish plan edits, acceptance criteria, technical comparisons and changes to evidence references. When the earlier revision contains a local failure or deviation, compare that outcome, procedure and evidence with the current result and retest. This comparison covers the two selected revisions only. Confirm any closure in the institution’s controlled records.

Saved v0.4.1 packets retain their original findings. To review earlier issues, generate a new packet from the corresponding library revisions and retained evidence. No existing logs are updated. In the development checkout, `php tools/rehearsal.php /tmp/larissa-rehearsal` generates the two reports and a summary in HTML, CSV and JSON from the same fictional upgrade. The deployed module includes no simulator.

## Working with local evidence

**Validation Reports** offers two direct previews, **Full validation packet** and **Change control report**. The standalone change report includes unresolved requirements, deviations, impacts, owners, follow-up and retest references, plus technical findings from each selected source. Only the primary source is compared with the baseline. The summary and change report use the same findings.

**Validation Requirements** now shows when a manual or documentary result belongs to another change, scope, release or baseline. A historical Pass stays visible and counts as **Not Verified**. Apply the intended selection before entering a result. Under **Review historical results**, edit the requirement to record a new retest or document why an unchanged reviewed pass applies. Reuse needs an external decision ID, reviewer role or code, date and rationale. Larissa cannot authenticate these entries. Keep the original signed records under institutional control.

**Upgrading from v0.4.0** preserves saved packets as originally assessed, including any previously credited results and omissions. Generate a new assessment for active work. Older local outcomes have no recorded change binding, so they start as historical. Read the [migration and rollback instructions](docs/validation-model.md#migration-and-rollback) before switching.

## Build a validation packet

1. Set a unique **environment and instance alias** in Larissa’s module settings before capturing evidence. These labels are required for the documentation workspace. Dashboard and profile checks still work without them.
2. Open **Control Center → Validation Requirements**. Save the intended use, validation plan and change reference. Add a local requirement with explicit acceptance criteria and risk rationale. The optional library of 15 examples is read-only and never activates or links to live runs.
3. Choose the evidence method. Map the scoped checks, or document a local procedure with external evidence IDs. Use sanitized text only. Never enter identifying information, secrets, paths, URLs or research content. Supporting documents stay in the institutional repository.
4. Collect evidence separately on the dashboard or in verification profiles. Select retained runs for the same installation and release. Preview the matrix and filter to investigate missing results. A configuration observation alone can never demonstrate an operational workflow.
5. In **Validation Reports**, choose the library revision and qualification scope. Apply the evidence selection, primary run and optional baseline. An earlier requirements revision allows comparison of changed criteria. Preview the complete packet or a single document. Print on US Letter or use the browser’s **Save as PDF**. JSON and CSV preserve structured traceability.
6. Choose **Save packet revision** to freeze the requirements, evidence, assessments and document identities. Reopen the saved revision from **Packet history** and export it to institutional storage. Viewing and exporting do not execute checks or store new packets.

The packet contains a **Validation Master Plan**, **Installation Qualification**, **Operational Qualification**, **Performance Qualification**, **Requirements Traceability Matrix**, **Risk Assessment**, **Validation Summary Report** and **Change Control and Revalidation Report**, followed by an evidence appendix. The VSR identifies incomplete evidence. All documents remain **For review**. The institution owns validation, risk acceptance, approval and release.

Read the [data model, assessment rules, retention and migration guide](docs/validation-model.md) before using the workspace. Developers can generate the fictional sample outside REDCap with `php tools/preview.php /tmp/larissa-preview` from the source checkout. Open `packet.html` or any of its individual views. The deployment ZIP omits the simulator.

## Installation

The display name changed in v0.3.6. Keep the existing `larissa` prefix so REDCap can find the same system settings and retained verification logs. The new package has its own manifest digest. This version extends the two native log event types introduced in v0.4.0. No database migration is required. Older versions may be unable to read the new revisions.

1. Confirm the destination is DEV, isolated from production. Export evidence before switching versions and keep the previous folder for rollback. For a new installation confirm the prefix larissa is available.
2. Use only the deployment ZIP. Extract the single folder to the local modules directory so that `modules/larissa_v0.6.0/config.json` sits beside `LarissaExternalModule.php`. Deploy the same files on each web node. The PHP process needs read access only. Keep tooling, development sources and archives outside the web root.
3. In **Control Center → External Modules → Manage** run Module Security Scanning and review findings before activation. Enable **REDCap Validation and Verification** at system level only. Leave project and all-project enablement off. The author email is a pilot placeholder.
4. Open **REDCap Validation and Verification** as a system administrator. No external service, project, credential, agent, scheduled task, shell access or PHP worker change is required. Administrator actions write only Larissa settings and evidence. The hosting framework may record normal access logs.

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

Use a distinct environment and alias before capturing baselines. After cloning a database change these labels before running Larissa. Operators supply these labels. Two copies with identical settings cannot be distinguished. Never enter hostnames, user names, credentials or identifying data.

## Verify the module

Open **Verification profiles and baselines → Verify module**. This runs ten local checks independent of the dashboard review. A first run without earlier profile evidence normally leaves LAR-008 unverified.

For integrity checks LAR-004 and LAR-006, compare the receipt against an independently trusted release source. Enter the second digest (manifest.json, 64 hex digits only) in the module setting. The first digest covers the ZIP. The local reference is only as trustworthy as the administrators who can change the module setting. If a site already sets the optional server variable LARISSA_MANIFEST_SHA256, it takes precedence. Conflicting or malformed digests fail. Update pins for upgrades and restore them on rollback. Without a reference, agreeing bundled hashes remain Not Verified. Investigate mismatches independently before continuing. Runtime checks examine fixed paths. The development bundle also contains an offline verifier for extra files and symlinks.

## Profiles and upgrade comparisons

1. Open **Verification profiles and baselines**. Full verification, Pre-upgrade and Post-upgrade each cover 44 definitions. Four deferred services remain Not Verified. The other five profiles cover smaller subsets. Qualification labels describe scope only.
2. Run Pre-upgrade and export the run. Keep its 24-character ID. After the ten-second cooldown select Post-upgrade with that full baseline. First compare without changing the host. A changed policy is shown separately from a regression. Previous expectations are preserved.
3. The profile archive lists the latest 25 runs, including self-checks. Use **Find run** to retrieve a retained profile by ID. Comparisons require matching site labels, library fingerprint and revisions. Record a fresh baseline for v0.6.0. Expired logs cannot be recovered by ID. Earlier standalone file or session histories are not imported.
4. Export JSON, CSV and printable HTML. Retain the evidence before local logs expire or you switch versions.
5. The separate nine-check dashboard controls review reminders. Profile runs do not complete a dashboard review. If recent evidence fails validation, new runs in the affected view pause. Intact entries can still be exported while available. Preserve the native logs and escalate for review. Never edit historical evidence to bypass a check.

## Reading an exported report

Each new report combines the scope and run ID into a stable document ID. All three formats for that run share the ID, revision **1**, status **For review** and evidence reference. A second run gets a new ID. Read the environment label, alias, execution time, versions, expectation and limitations together. Archived profile runs from before v0.3.5 keep their original format. Dashboard reports retain historical observations and expectations.

| What the report displays | Raw status | Meaning |
|---|---|---|
| Observed for a readable release with no target | Pass | Detection succeeded. No site policy was evaluated. |
| Observed for profile PHP version or authentication method | Pass | The profile identified the value. The dashboard separately checks Larissa’s PHP minimum. Login behavior needs a local test. |
| Observed for an optional extension or service flag | Not Applicable | The site has set no requirement for this reading. |
| Pass or Warning with an explicit release target | Pass or Warning | The installed release matches or differs from the target. |
| Not Verified | Not Verified | The signal is unavailable or the service requires separate evidence. |

Use the scoped check ID when citing a result. The `requirement_key` identifies the original mapping point. Local requirement IDs remain independent. Shared technical facts can support multiple rows but cannot earn duplicate technical credit. A reviewed exact IQ mapping needs the same expected result as the retained verification and a supported Pass. Missing, conflicting or merely observed evidence leaves the criterion open.

## First DEV run

1. Confirm that opening the dashboard creates no verification run. Expand **Quick guide**. Select **Run** beside **REDCap release** and compare the observation to your intended build. Investigate any unexpected version before continuing. On a fresh DEV installation, verify that both views show **Observed** with no target. Set a temporary different target in Larissa only, rerun the release check in each view and expect **Warning**. Restore the intended setting and reopen both views before collecting a baseline.
2. Wait five seconds. Select **Run all 9 checks**. In **External Modules → View Logs**, confirm a single `Larissa verification run` entry for that action. Compare the run ID and operator with the dashboard. Expand a row for its method and limits. Resolve open tasks and use **Recheck** for individual observations.
3. Open **Run history**. Compare the previous entry’s document ID, labels, expectations and values across JSON, CSV and Print view. Repeat for a profile and a self-check. Refreshing, selecting and exporting must leave the run count unchanged. If upgrading, confirm retained observations still carry their original versions and expectations.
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

**Pass** applies to the stated criterion. **Warning** calls for review. **Fail** marks a definite mismatch. **Error** means the check could not complete. **Not Verified** indicates missing evidence. **Not Applicable** means a criterion does not apply. **Not run** marks a check absent from the selected snapshot. Service behavior requires independent follow-up.

## Evidence and access

- Only authenticated, system-level REDCap super users can use the module. All operations require the module to be enabled. Runs require a deliberate POST via the authenticated framework action or a standard form. Exports use POST. Native authentication and CSRF protections remain enabled. There are no public routes, project actions, background jobs or outbound service calls.
- Each new run writes one native module log entry and checks the saved snapshot before confirming success. The host can record a username, IP address and timestamp automatically. Larissa displays the recorded operator to authorized users when available. Exports omit username and IP. Exports still contain internal software versions and technical information. Handle them under local policy.
- The checks do not read or change research records. History uses the module log and reads the previous v0.1.0 history setting without rewriting it. Prior runs lack operator information. History availability depends on local log and setting retention. Use approved storage for evidence you need to keep.
- The dashboard compares site labels, REDCap, PHP, Larissa, the check library, the expected release and the review interval. A mismatch, an unknown REDCap build or elapsed interval calls for a new full run. Earlier results retain the expectations used when captured. Checks run on the node handling the request.
- The current task list combines the most recent full set with later individual rechecks in the same environment. It considers up to 25 recent native runs plus available legacy entries. If a baseline falls outside this window, run all nine again. Older native pages remain browsable. Change indicators compare the latest available observation for each check in that window.
- Use one operator at a time. Dashboard runs use a five-second cooldown and stale-form checks. Profile runs use a separate ten-second cooldown. Simultaneous requests can still race. Revision saves reject stale forms. Only one administrator should edit a site’s library or save packets at a time. Formal validation, approval, long-term archiving and tamper protection require separate processes.

## Scope and future work

Rehearse a change on DEV with the site’s QA team. Confirm authorization, local procedures, evidence reuse, native log retention, browser printing, retrieval and rollback on this build. Concurrent editing controls, bulk import and wider system inventory remain future work. Larissa does not automate project workflows, execute remote tests, take backups, trigger infrastructure snapshots or issue electronic signatures or compliance determinations.

## Troubleshooting and rollback

- If the Control Center link is missing, check folder nesting, case, read permissions, the selected version and framework support. Confirm all DEV nodes have identical files.
- For access or token errors, reopen the dashboard from Control Center in a fresh super-user session. Keep authentication and CSRF protections enabled.
- If evidence cannot be confirmed, review the native module log before retrying. A write may have succeeded before its confirmation failed. Do not share raw server logs, tokens or private data publicly.
- To roll back, export needed evidence and switch back to the prior installed version through module management, or disable Larissa. Verify the result on all DEV nodes. Remove only the inactive version's directory if needed. Older versions may not read the new evidence schema. Export first. Follow local retention procedures for stored logs and settings.

## Framework references

[Vanderbilt module requirements](https://github.com/vanderbilt-redcap/external-module-framework-docs/blob/main/requirements.md) · [Module pages](https://github.com/vanderbilt-redcap/external-module-framework-docs/blob/main/pages.md) · [Native logs](https://github.com/vanderbilt-redcap/external-module-framework-docs/blob/main/methods/logs.md) · [AJAX](https://github.com/vanderbilt-redcap/external-module-framework-docs/blob/main/ajax.md) · [Security](https://github.com/vanderbilt-redcap/external-module-framework-docs/blob/main/security.md)
