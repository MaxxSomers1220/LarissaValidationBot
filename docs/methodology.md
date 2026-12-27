# REDCap Validation and Verification · Methodology

**v0.7.2 · Requirements and validation documentation · DEV candidate**

Larissa helps a REDCap administrator answer three questions after a change. Which installation did we examine? What did each check establish? What still needs local evidence?

This is Rigby’s Cloud’s independent approach to verification. Each institution defines its intended use, decides which risks matter and retains responsibility for validation and release decisions. A site can use Larissa entirely within its own REDCap installation. No shared test repository, external account, network connection to another institution or regulatory framework is required.

## Plan the review around risk

1. **Define the change.** Record the intended REDCap release, affected workflows, environment and a non-sensitive local change reference. Identify which components sit outside REDCap, including identity providers, mail delivery and storage.
2. **State the expectation before testing.** Give each local requirement a reference and a measurable outcome. For a release check, decide whether the task is to identify the running release or to compare it with a specific target.
3. **Prioritize by consequence.** Consider what a failure could do to participant safety, confidentiality, data integrity or availability. Check access restrictions and the integrity of the installation before relying on workflow results. Record why any affected function is excluded.
4. **Choose evidence that answers the question.** A configuration value may narrow the scope of a manual test. A critical workflow can still require a demonstration in an isolated test project. Record any remaining gap even when the related technical check passes.

Larissa does not assign risk scores. The site selects risk classifications, records impacts, mitigations and remaining actions in the local library and retains acceptance decisions in its controlled process.

## Choose an evidence method

| Method | Question it answers | Example and boundary |
|---|---|---|
| Automated observation | What can the module read? | With no target, the installed REDCap version is a reading. The site has made no release judgment. |
| Automated verification | Does a specific observation meet a stated expectation? | Comparing the installed version with an explicit target checks equality. A match says nothing about outstanding patches or workflow behavior. |
| Manual verification | Can a person demonstrate the required behavior? | For `profile/SVC-4`, a designated tester can document delivery to an approved DEV mailbox. Keep address details and message contents out of the evidence. |
| Documentary evidence | Which controlled record supports the conclusion? | For `profile/SVC-3`, review an authorized job history against the expected schedule. Record a sanitized reference, time window and conclusion. |

Larissa executes the two automated methods. Deferred service entries indicate the method a site can use to close a gap independently. Their automated status remains **Not Verified**. Record manual and documentary outcomes separately in the requirements revision. Keep the evidence itself and formal review records in institutional storage.

## Services requiring separate verification

These activities belong to the local testing plan. Retain the full evidence under institutional controls. Use only sanitized references in Larissa.

| Service | Method | Site activity |
|---|---|---|
| API access | Manual verification | Exercise an authorized API request against a synthetic project. Keep credentials outside Larissa. |
| Email delivery | Manual verification | Confirm receipt in an approved test mailbox. |
| File storage | Manual verification | Upload and retrieve an approved synthetic file. |
| Survey workflow | Manual verification | Exercise the intended survey path in a dedicated test project. |
| Authentication and SSO | Manual verification | Confirm the configured sign-in method and sign-out behavior with designated test accounts. |
| Scheduled jobs | Documentary evidence | Review recent job executions and failures in the authorized administrative tools. |
| Recovery testing | Documentary evidence | Review the latest authorized recovery exercise record. Larissa never accesses backups. |

## Test consistent intended performance

For work under [21 CFR 11.10(a)](https://www.ecfr.gov/current/title-21/chapter-I/subchapter-A/part-11/subpart-B/section-11.10), use these checks as specific evidence about the named behavior. Each check runs with versioned inputs and compares the result to an independently specified expectation. Keep the generated run ID with the applicable validation or change record.

| Check | What the result establishes |
|---|---|
| `profile/OQ-04`, `05`, `09`, `13`, `17`, `18` | The PHP evaluator applies six literal conditions from the Larissa Test v1 synthetic dictionary. The 18 cases cover a yes/no condition, checkbox membership, rounded line total, survey route choice, visit outcome and a three-way OR. Show and hide describe predicate decisions. QA-09-2 expects four units at 25.00 to yield 100.00 and show the high-value field. A strict greater-than comparison fails that case. |
| `profile/OQ-EM1` through `EM5` | The installed [External Module Framework](https://github.com/vanderbilt-redcap/external-module-framework-docs/blob/main/methods/README.md) extracts the selected codes while ignoring a second field, validates integers, encodes nested display values, removes disallowed field-name characters and converts integer values to strings while preserving a numeric-looking string and null. The integer test checks valid conversions on either side of two expected rejection exceptions. |
| `profile/OQ-F01` through `F03` | Larissa processes a synthetic result through JSON and CSV, rejects an edited copy, protects a formula-like cell and checks the classification of release readings and baseline changes. |

A group counts checks. Each branching check passes only if all its cases match. The Operational Qualification document shows each calculation or rule and decision. The summary and change report use the same source rows. The change report compares the primary profile only. Select both runs from the same test library to assess a regression. An error or unavailable method remains a separate finding.

The site can associate the results with a local requirement as **Supporting only**. This preserves the distinction between evaluating a rule, exercising a framework function and accepting a configured research workflow. A result concerns only the named input and execution method.

## Interpret the automatic capture

The first **Save and verify system** action and subsequent **Verify System** requests each record three sources. The dashboard shows the latest retained assessment for those labels. Its change summary uses the original comparison, even if a different baseline is eligible for the next run. Report totals count 65 scoped results. The full profile supplies the technical comparison, dashboard readings supply a second view of selected facts, and self-checks concern Larissa. A shared database query is a single observation. The comparison uses the full profile only. An earlier library is compared when it was frozen in the selected baseline packet and the current revision is newer.

Read the comparison groups separately. A worse comparable ranked result indicates a potential regression. A new error or missing observation indicates unavailable evidence. Policy changes, changes in method or scope, and ordinary reading changes have their own groups. An unchanged negative finding is still outstanding. Conditions that improve still need review. The timestamp suffix on a successful time zone observation changes by design. A baseline comparison identifies differences between captures and cannot identify the code change that caused them.

A first run, unknown reference or changed profile library can leave the comparison unavailable. A packet without institutional requirements reports the automated evidence and keeps validation incomplete. The institution determines intended use, acceptance, risk and disposition.

## Keep three questions separate

| Subject | Evidence available | Limits |
|---|---|---|
| The external module | **Verify module** examines package consistency, host prerequisites, evidence handling and report generation. | Independently confirm the release digest, host access rules, real downloads and retention. A matching file hash cannot establish correct behavior. |
| The local REDCap installation | The dashboard and profiles examine configuration, runtime signals and a fixed database connectivity probe. | Results describe the request and the responding web node. Check other nodes, upstream TLS, clock accuracy and service behavior separately where relevant. |
| A study or business process | The site can use synthetic cases and its own workflow records. | Larissa neither opens project data nor runs project tests. A separate test plan must cover applicable permission boundaries, calculations, exports and audit history. |

## Trace a requirement to evidence

Use the **scoped check ID** when referring to a result. For example, `review/ENV-03` checks the time zone, while `profile/ENV-03` checks database connectivity. A shared fact name can explain why two checks examine the same setting. Counting both does not extend coverage.

In **Validation Requirements**, associate local IDs with scoped checks. The native `requirement_key` remains visible on the evidence. Each library revision captures its original criteria and mappings. A saved packet preserves its assessment even if the institution later changes a criterion. Larissa never updates a verification log to add an association.

For each requirement, keep the expected outcome, risk rationale, evidence method, check or procedure ID, document or run reference, result, limitation and follow-up together. For example, a site might record the following two requirements.

| Example local reference | Expected outcome | Evidence to collect | Remaining work |
|---|---|---|---|
| SITE-01 | The running REDCap release matches the change record. | Compare `review/ENV-01` with the specified target. Retain the report and the applicable change record revision. | Investigate any mismatch. An unset target leaves the policy question open. |
| SITE-02 | Authorized users can sign in and end a session. | `profile/SEC-01` can identify a recognized authentication method. Link a separate DEV sign-in and sign-out procedure. | Record the actual session behavior. A recognized authentication method alone cannot demonstrate enforcement. |

These examples contain no executed results.

## Decide what counts as evidence

For each requirement, apply the local scope decision and record why anything is deferred or excluded. Deferred work remains unresolved. A requirement without execution is **Not Run**. A check that lacks sufficient evidence remains **Not Verified**. Both are visible in the RTM. Use **Observed** for readings that support a review without establishing a requirement.

A site may explicitly mark a narrow IQ criterion as an exact automated verification after reviewing the checks. Each check must match the expected result recorded at execution and supply a genuine verification pass. Repeated readings of the same fact earn no additional technical credit. Contradictory current findings require reconciliation. OQ and PQ require local testing or controlled documentary evidence. Record the procedure, execution date, result and evidence reference, then confirm the work and complete local review. Keep deviations open until the response and retest are documented.

## Reassess a change

Before an upgrade, record a unique change reference, affected workflows, review responsibilities, baseline, justification, rollback plan and controlled authorization reference. Save a packet revision for the original scope. Enter only sanitized reference codes and roles. The external record links actual people to the tester, reviewer and authorizing roles. The administrator entering an outcome may be a different person.

After the change, reapply the evidence selection and review historical results one by one. A previous sign-out test is historical when the release or change differs. If authentication behavior may have changed, repeat the controlled procedure and reference fresh evidence. When the site can justify reuse, explain how the change impact, risk and intended use support reliance on the original evidence. Reference a dated external decision. Missing original context calls for an independent check of the underlying record. Retest when there is doubt.

In **Validation Reports**, compare a technical baseline separately from earlier criteria. A change in the installed release, a new technical target and a revised institutional acceptance criterion are three distinct facts. Investigate potential regressions and unresolved findings with the owners of affected workflows. The VSR flags incomplete evidence for any open applicable requirement or an empty applicable scope. Coverage describes evidence in the selected scope. It cannot establish regulatory compliance or justify release by itself.

In the change report, distinguish a changed acceptance rule from an updated evidence ID. For example, a corrected export map can produce new evidence against an unchanged expected field list. Select an earlier requirements revision that includes the failure. Trace the issue ID to the original result, corrective action, repeated procedure, new evidence and external disposition. Check intermediate revisions separately. A successful retest cannot itself demonstrate authorized closure.

Look for missing high-risk workflows even when a filtered subset has passed. Check the review priorities against the actual institutional scope. Missing owners, technical concerns, earlier findings and unfilled change controls are independent of the number of verified requirements.

Read the standalone change report alongside the summary. Reconcile all open local issues, deviations, unassigned actions and technical findings, even when the baseline shows no regressions. Investigate missing comparisons. Retain the implementation, retest and human disposition records in the institutional system. Have another authorized person retrieve the packet and the referenced originals and reconcile the electronic and printable versions. Review the applicable recordkeeping rules and institutional procedures independently.

The [validation model](validation-model.md) defines the eight report views, coverage counts, evidence rules and native archives. Record a packet revision for a review milestone and export a controlled copy before the host expires its logs. A later packet or retest gets its own identity.

## Interpret and retain a native verification report

JSON, CSV and printable HTML represent the same run. A repeat export does not create a new test. A retest creates a new run. Preserve the original evidence, since review reminders or historical context can change at export.

| New report fields | How to read them |
|---|---|
| `document_id`, `evidence_reference`, `scope` | The stable ID combines `LAR-REVIEW-`, `LAR-PROFILE-` or `LAR-SELF-` with the run ID. The evidence reference pairs the scope and run ID. |
| `document_revision`, `document_status` | Revision **1** and **For review** describe the document. A later run has its own ID. |
| `environment_label`, `instance_alias`, `started_utc` | These identify the configured environment and the run’s start time. |
| `redcap_version`, `module_version`, `library_version` | These identify the installed REDCap release, Larissa release and relevant test library. Libraries can have distinct versions. |
| `verification_method`, `requirement_key`, `display_status`, `status` | Each result distinguishes the evidence method, local mapping key, human-readable label and raw status. |

New profile and self-check snapshots retain these fields. Archived profile runs from before v0.3.5 keep their original format. Dashboard reports use the original observations and expectations. An upgrade does not migrate historical logs.

- Read the expected result, actual value, method and limitation alongside the status. A **Pass** applies only to the stated criterion. **Warning** calls for review. **Fail** records a definite mismatch. **Error** means execution failed.
- **Not Verified** means the required evidence was unavailable or the check was deferred. **Not Applicable** means no criterion applies to that result. Neither counts as a pass.
- **Observed** is a display label. A readable REDCap release without a target, the profile PHP version and a recognized authentication method retain the raw status **Pass** for detection alone. An optional extension or service flag observed without a site requirement retains **Not Applicable**. These observations carry no policy verdict. The dashboard PHP check separately compares the runtime to the module minimum.
- Retain the report with the site label, installed versions, test library version, UTC execution time, baseline ID where relevant and independent release receipt. Keep the review record in controlled local storage. Neither a generated nor a customized alias authenticates the host. A checksum cannot establish reviewer identity or recover a deleted log.

Investigate discrepancies and record their effect, action taken and retest reference. Document any unresolved gap and the site’s decision separately. Larissa does not issue approvals, electronic signatures, certificates or compliance determinations.

When the same run ID appears twice in a loaded history or a lookup returns more than one match, preserve the source log and investigate. Never substitute the newest match. If a comparison has lost its original baseline, retain the gap in the change record. A new run can provide evidence for a new assessment but cannot recreate the missing original.

## Scope of this release

The DEV candidate supplies read-only checks, comparison runs, a versioned requirements library, local outcome references and validation documents. Independent institutional review remains essential. A broader system inventory remains future work. It provides no remote execution, project automation, infrastructure backup or snapshot controls.

## Optional reading

- [Baker et al., *Consortium-driven rapid software validation for Research Electronic Data Capture (REDCap)*](https://doi.org/10.1017/cts.2024.671) describes shared feature testing and the need for site-specific gap analysis.
- [Cheng et al., *Supporting rapid innovation in research data capture and management*](https://doi.org/10.1093/jamia/ocaf073) describes the REDCap External Module Framework and its governance.

These papers provide context. Larissa runs independently of the authors’ institutions and does not distribute or execute their validation packages.
