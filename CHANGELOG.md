# Release history

## 0.7.2 · Control Center navigation and print previews · DEV candidate

- Preserve the destination when framework URLs use numeric HTML entities. Show a recovery message for missing module context and malformed profile requests. Include a results link when a browser does not follow a successful verification redirect.
- Open all print previews in the same tab with a return link that stays off the printed report. Keep JSON and CSV downloads, existing access checks and stored evidence.
- Exercise the rendered links and forms in fresh PHP processes. Confirm navigation, host authentication and print behavior on DEV.

## 0.7.1 · Control Center setup and dashboard · DEV candidate

- Set missing labels and start verification from the dashboard. Larissa suggests a random alias and preserves existing settings.
- View the latest results, changes against the recorded baseline and five recent packets. Open **Advanced tools** for individual tests and custom reports. The [methodology](docs/methodology.md#services-requiring-separate-verification) now covers separate service tests.
- Keep v0.7.0 evidence and compatible full-profile baselines. The log schema stays the same. Update the manifest pin for this build.

## 0.7.0 · Administrator automation · DEV candidate

- Verify System records three scoped sources and one frozen packet. Generate the validation packet and standalone change report from that capture and reopen both through Evidence History.
- Select compatible full profiles by site and keep the pre-change reference for repeat tests. Separate policy changes, changed readings, regressions, missing evidence, improvements and persistent issues.
- Add two synthetic framework checks and an independent offline qualification exercise. Capture a new baseline before the next host upgrade because the full profile now contains 46 definitions.
- Preserve the advanced workspace and earlier evidence. Export v0.7.0 packets before rolling back. See [migration and rollback](docs/validation-model.md#migration-and-rollback).

## 0.6.1 · Evidence and reporting cleanup · DEV candidate

- Validate profile logs one at a time when selecting evidence. Expand only the requested runs and baseline, and reuse identical dashboard check definitions within the request.
- Index mappings and conflicting facts once, assess edits once and reuse CSV context. Share one edit form across the requirement list and one download policy across all three report sources.
- Reject conflicting source IDs, ambiguous older lookups and unexpected uploads. Check matching release versions at packaging time. Keep native logs, stored assessments and the v0.6.0 profile fingerprint intact.
- Remove the superseded v0.3.1 staging tree, unused mock storage and redundant wrappers. Add a repeatable offline benchmark and historical replay tests through v0.6.0.

## 0.6.0 · Automated logic and functional testing · DEV candidate

- Added a focused profile with 18 synthetic cases across six visibility rules, three calls to framework helper APIs with controlled inputs, and three tests of Larissa evidence functions. Individual tests, operational qualification, full verification and upgrade comparisons share the same execution path.
- Added procedure-level evidence to Operational Qualification and grouped results to the validation summary and change report. Evidence follows the selected run automatically and is separate from the institutional requirements count.
- Retained the existing native logs, access rules and cooldown. The profile fingerprint changed. Capture a fresh baseline before a REDCap upgrade. Older snapshots remain exportable.

## 0.5.0 · Review priorities and earlier findings · DEV candidate

- The full packet, standalone change report and Control Center flag omitted requirements, unresolved high-risk work, missing owners, incomplete controls and technical concerns. These prompts leave requirement verification counts unchanged.
- Compare two selected requirements revisions to trace an earlier finding through corrective action and retest. Changed evidence references and plan details are separated from changes to acceptance criteria.
- Added a deterministic [offline inspection rehearsal](docs/inspection-rehearsal.md), structured export tests and historical replay checks for v0.4.0 and v0.4.1. See [migration and rollback](docs/validation-model.md#migration-and-rollback).

## 0.4.1 · Evidence reassessment and change control · DEV candidate

- Bound manual and documentary results to an evidence cycle, scope, REDCap release and baseline. Historical passes require a fresh test or documented reuse. Retained v0.4.0 reports keep their prior assessment and exports.
- Added explicit retests, tester and reviewer roles, owner and change controls. The two direct report previews share open requirements, deviations, comparison gaps and technical findings across selected sources, including unmapped checks.
- Extended structured exports and added offline regression, upgrade and layout checks. Review [migration and rollback](docs/validation-model.md#migration-and-rollback) before switching versions. Reassess active work and keep old packet copies.

## 0.4.0 · Validation documentation and traceability · DEV candidate

- Added system-level Validation Requirements and Validation Reports pages, a versioned local library, an isolated 15-requirement example, manual and documentary references, and review and retest tracking.
- Added a shared evidence model and eight printable reports with a register and evidence appendix. A saved revision retains the criteria and findings behind all views. Requirement coverage distinguishes missing work and repeated observations.
- Added two append-only native log events. Existing verification history and settings are unchanged. Follow the [migration and rollback instructions](docs/validation-model.md). Use a fresh package pin and baseline on DEV.
- Added offline packet fixtures, archive and access tests, historical replay tests and optional US Letter geometry checks. Live DEV verification is still required.

## 0.3.6 · Display name update · DEV candidate

The module list, Control Center, verification views and printable reports now use **REDCap Validation and Verification**. The description retains the LARISSA acronym and its expansion. The self-check button is **Verify module**. Existing folder prefixes, identifiers, settings and historical log event names are unchanged. Use the v0.3.6 manifest digest when updating a pinned installation.

## 0.3.5 · Validation Foundation · DEV candidate

- Added an independent verification methodology, four evidence methods and stable keys for future mapping to local requirements. Each institution retains its own requirements and review records.
- Added a document ID, revision, **For review** status and evidence reference to new reports. Report fields identify the environment, alias, execution time, software and library versions. Each result separates the display label from its raw status.
- Aligned the dashboard print view with **Observed** for successful version detection without a target. An explicit target enables a comparison in both views.
- Extended the DEV checklist to cover mismatched targets, service limitations, consistent exports and rollback. Preserve existing evidence and start a fresh baseline. Older profile snapshots keep their original format.

This release adds no project access or remote execution. Wider system inventory and requirements management remain future work.

## 0.3.4 · Site portability · DEV candidate

Removed the preset release target. Added optional local labels and policies, normalized HTTPS and PHP readings, scoped identifiers, retained profile lookup and module-based manifest reference. Historical evidence keeps its original expectations. Begin a new comparison series after upgrading. System specification inventory remains deferred.

## 0.3.3 · DEV candidate

Added ten self-checks, a detached digest receipt, a packaged manifest, an offline release verifier and governance documents. No new project access, scheduled work or database schema changes. Self-checks share the profile log window. Export baselines before rollover.

## 0.3.2

Consolidated native access controls, review history and profile comparisons. The original 0.3.1 session and file stores remain outside the native log reader.

## 0.3.1

Introduced version-aware comparisons in the separate staging implementation.
