# Validation model and document control

**v0.4.0 DEV candidate · Schema 1**

The module assembles one assessment from an institutional requirements revision and selected, previously retained evidence. Eight documents and an evidence appendix read that assessment. Opening either page, previewing, printing, filtering or exporting never starts a verification run. Saving a revision is a separate administrator action. All document statuses are **For review**.

## Establish a local scope

1. Give this installation a unique environment and instance alias in Larissa’s system settings. Use the same labels when collecting the evidence. A database clone with the original labels is indistinguishable from the original host. Relabel clones before use. Keep a controlled record of label changes.
2. Open **Validation Requirements** as a system super user. Save the plan and intended use. Enter responsibilities by role, qualification strategy, acceptance rules, maintenance, retention, change control, local change reference, impact, proposed disposition and review notes. Blank sections remain visible as institutional input needed.
3. Create requirements with locally meaningful IDs. The sample library is optional, read-only and isolated from both live evidence and local revisions. To adopt an example, assess it independently and enter a local requirement with its own ID, acceptance criteria and evidence plan.
4. Choose a qualification, applicability, risk rationale, verification method and expected result. Map zero or more scoped checks and specify any local procedure and document references. **Supporting only** is the default. Mapping a check never executes it.
5. Select relevant existing runs and apply the scope. Search and filter the requirement list to investigate gaps. The **qualification scope** changes the assessment. Search and list filters leave it unchanged. Use **Preview traceability matrix** to check the entire applied scope.
6. In **Validation Reports**, select a library revision, scope title, qualification scope, current evidence and optional baseline and earlier library revision. Apply the selection before generating a view. The primary run supplies the lead identification and comparison. Use **Save packet revision** to retain all views together. Record the packet ID and export the result from **Packet history**.

## Records and relationships

| Object | Stored content |
|---|---|
| Library | A 24-character hexadecimal ID, sequential site revision, parent ID, UTC creation time, site, example flag, plan and complete requirement map keyed by local ID. There is no local revision until the first save. |
| Requirement | Immutable local ID, title, description, source and reference, criteria, expected result, category, applicability, method, mapping mode, scoped check IDs, procedure text and IDs, external evidence IDs, local status, outcome and date, limitations, review, deviation, exception, remediation and retest references. |
| Risk entry | Classification, rationale, impact, mitigation and remaining action on each requirement. Identical entries share a register row with their requirement IDs. The institution chooses ratings, response, owners and risk acceptance. |
| Run | Source kind, run and document IDs, profile name, environment and alias, evidence time, REDCap, module and library versions, available library fingerprint, baseline reference and normalized checks. |
| Evidence row | Source run, scoped ID, original mapping key where available, underlying fact, document and site identification, timestamp, versions, available check revision, expected and actual result, raw and display status, verification method, limitations and native comparison fields. |
| Assessed requirement | Definition plus linked evidence, assessment status, actual result, gaps and verified flag. Each requirement can cite many checks and references. The same check or reference can appear in several requirements. A missing mapping never creates synthetic evidence. |
| Packet | Site, scope and category, library snapshot, selected runs and baseline, assessed rows, coverage, change rows, earlier library ID and criteria differences, creation time, renderer version, document IDs and revision. Saved results are read directly without recalculation. |

The local requirement ID is stable across edits. It differs from a native check’s mapping key, such as `LAR-REVIEW-ENV-03`. The scoped ID distinguishes dashboard `review/ENV-03` from profile `profile/ENV-03`. The first examines the time zone. The second examines the database. `self/LAR-003` belongs to the module’s verification scope. A fact such as `database.connectivity` links repeated observations without substituting one scope for another.

The administrator supplies only selection IDs. The server resolves checks from stored snapshots through the existing history readers. The active site must match every library, run, evidence row and baseline. Unlabelled history remains available through the original exporters. Select up to one current run per source, all for the same REDCap version. Confirm the dates and responding nodes are appropriate for the intended change. Choose a baseline for an earlier release separately. Recent menus use 25 dashboard and 25 combined profile and self runs. To find an older run enter its source and full ID, for example `review/` followed by the run ID.

## How evidence is assessed

- **Automated observation** records a technical reading. A detection-only raw Pass can display as Observed. Optional flags may retain raw Not Applicable. Neither supplies verification credit.
- **Automated verification** can satisfy a narrow IQ requirement only when the site selects **Exact technical criterion** and **Reviewed**. The reviewer must ensure the full criterion means exactly what the checks test. Every mapped check must be present, have recorded provenance and a result, use automated verification, show raw and display Pass and match the requirement’s expected text exactly. For example, `review/DB-01` expects `One row with the value 1`. It cannot establish backup, recovery or failover. A contradictory current warning, failure, error or unverified result for the same fact blocks credit. Mapped readings on OQ, PQ and Other remain supporting evidence.
- **Manual verification** and **Documentary evidence review** require actual local work. Supply the procedure, its ID, the execution date in UTC, a sanitized result, an external evidence reference and explicit confirmation when saving a result. A Pass requires Reviewed status. The module cannot authenticate a reference, assess the quality of an uploaded document or perform a project test. There is no upload mechanism. The earlier native method label Documentary evidence is preserved.
- **Not Run** describes absent execution. **Not Verified** describes insufficient proof. Warning, Fail and Error remain unresolved. **Deferred** requires a rationale and remains applicable and unresolved. **Not Applicable** requires a rationale and is excluded from the applicable count. A native Not Applicable cannot exclude a local requirement.
- **Coverage** counts applicable requirements once. Verified means a supported criterion Pass. Unresolved equals applicable minus verified. Deferred, observed and not-run counts describe subsets. Counts do not measure regulatory compliance. Repeated technical facts count once. In library order a subsequent technical match supported entirely by facts already credited is shown as Observed with a consolidation gap. Multiple distinct manual procedures remain separately reviewable.
- **Changes** to criteria, applicability, procedures and mappings reset local review. Clear the prior outcome, date and result to Not Run before changing tested manual criteria or references. Save the revised definition, then document new work. Any recorded deviation, exception or Needs action review prevents a Pass. Preserve the earlier revision and evidence. To close a resolved issue, retain its corrective action and retest references, clear the open issue on a new revision and document the review. Record acceptance decisions externally.
- **Incomplete evidence** is explicit in the VSR for any unresolved applicable requirement or an empty applicable scope. A fully supported subset says nothing about omitted workflows, unfilled planning sections, residual risk acceptance or authorization. Validate the scope independently.

## Document views

| View | Contents |
|---|---|
| VMP | System identification, scope, intended use, institutional sections and missing inputs. |
| IQ | Installation acceptance criteria, retained technical findings, limitations and documentary gaps. |
| OQ | Operational procedures and observed behavior. Configuration alone cannot establish a workflow. |
| PQ | Local intended-use workflows, manual outcomes, references and remaining work. |
| RTM | Requirement IDs, criteria, methods, source links, results, coverage and gaps. |
| Risk Assessment | Institutional ratings, impact, safeguards, supporting verification and remaining actions. |
| VSR | Activities and qualification references, coverage, deviations, missing evidence, risks and human review. |
| Change Control and Revalidation | Change reference, selected run IDs and versions, observation and target differences, affected requirements, potential regressions and follow-up. |
| Evidence appendix | Raw and displayed results, methods, execution expectations, scope, dates and limitations. |

For a retained post-upgrade comparison use its recorded baseline. A missing original baseline is identified as unavailable. Different baseline IDs cannot be substituted. Manual comparisons require the primary source, a distinct earlier run and matching site. Changed expectations are separated from technical regressions. Changes in library version, fingerprint or check revision require comparability review for ad hoc comparisons. An earlier local library revision supplies an independent comparison of acceptance criteria, expectations, classifications, applicability, procedure and check mappings. Review local changes separately from changes in the system.

The complete printable packet includes a cover and register. Individual views share the same IDs. Use US Letter portrait, default scale and background graphics, with browser headers and footers off. Select **Save as PDF** if available. Check every page before filing. Browser pagination can vary. No server PDF engine is required.

JSON preserves the full assessment. CSV rows identify associations, requirements without an observation, current and baseline evidence, comparisons, criterion changes and plan sections. Filter by `row_type` and group by requirement ID. Use the summary fields for totals. Repeated association and evidence rows must never be added together as coverage. CSV flattens line breaks and guards spreadsheet formula prefixes. Both structured formats retain the reconciliation context for the selected view, including the complete library and source snapshots. Restrict distribution accordingly.

## Storage, access and retention

Only authenticated super users with the system module enabled can reach these Control Center pages. The module rejects project, record, anonymous and file-upload requests. Native EM authentication and CSRF validation remain enabled. State changes require POST. Selections use fixed codes, registered scoped checks and validated IDs. No new project, user, configuration, database table, scheduled task or remote interface is created.

Use only non-sensitive text and opaque document references. Never enter identifiers of people, participant data, record contents, credentials, hostnames, network addresses, paths, URLs or pasted logs. Input filters can catch only some mistakes. Local administrators are responsible for screening all text. References are codes beginning with a letter, up to 48 characters each, with letters, digits, dots, underscores and dashes. Up to 16 procedure and 16 document codes per requirement are supported. A library holds up to 100 requirements. Titles and scope permit 120 UTF-8 bytes, notes 600 and other plan sections 1,200.

`Archive.php` calls the framework’s `log` and parameterized `queryLogs` methods. It appends one **Larissa requirements revision** or **Larissa validation packet** event per explicit save. Each event has a SHA-256 site partition in `lr_site`, an ID in `lr_run`, a schema 1 metadata header in `lr_evidence` and eight bounded values `lr_piece1` through `lr_piece8`. The header identifies the event, site, parent, revision, creation time, scope, document, library revision, encoding and SHA-256 digest of the JSON. The payload uses base64, with DEFLATE when zlib is available. Limits are 48,000 characters per part and 8 MiB decoded JSON. Large revisions may hit storage limits earlier. Keep zlib available to reopen compressed history. There is no silent truncation or update to earlier entries.

The module checks current revision IDs to reject stale forms, verifies the returned log receipt and reads back the complete snapshot. A missing, ambiguous or damaged entry cannot produce a successful replay. Use one editor at a time. EM logging provides no atomic comparison-and-append lock. Simultaneous writes can create a fork. Unexpected recent revision sequences pause normal work. Preserve the log and contact the local administrator before proceeding. A failed acknowledgement may still have created a log event. Do not resubmit blindly.

Recent history lists up to 50 revisions per event type and site. Older retained revisions can be opened by ID. Library IDs are random. Packet IDs derive from the selected evidence, definitions, comparison inputs, scope and site-wide packet revision. An unsaved preview uses the next revision. A later save advances it. Use **Packet history** for the frozen timestamp, original IDs and results. Historical HTML uses the installed renderer with stored findings. Keep a controlled PDF or HTML copy if exact typography matters.

Native log retention applies to both revisions and packet evidence. The framework may record access metadata separately. Compression and checksums provide neither confidentiality nor formal tamper protection. Regularly export controlled copies with IDs, receipt and supporting references before expiration, rollback or removal. Keep external source documents in the institutional repository. An expired source run cannot be selected for a new association. An intact saved packet still contains its original evidence. There is no restore-by-upload or automatic purge feature.

## Migration and rollback

1. Export current evidence and preserve the previous version folder, module settings, digest and approved backups. Confirm host retention and capacity with the REDCap administrator.
2. Use the versioned v0.4.0 deployment ZIP alongside the existing folder on every DEV node. Retain the `larissa` prefix. Verify the package independently, scan in Control Center and switch versions at system level. Update the release pin. There is no database migration, backfill, automatic template activation or rewrite of native logs.
3. Confirm the correct environment and alias, open prior exports, test one local revision and packet, verify readback and run a fresh baseline. Earlier profiles may lack document IDs or methods. Absent provenance cannot establish a technical pass.
4. For rollback, export native reports, saved packets and JSON for the latest local requirements first. Switch back to the previous version and restore its pin on every node. Verify access to original reports. Older versions ignore the new event names. Keep those events and the prefix intact. Re-enable v0.4.0 under the same labels to read retained revisions. If a rollback cannot be verified, disable the module and follow the site incident process.
