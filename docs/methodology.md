# REDCap Validation and Verification · Methodology

**v0.3.6 · Validation Foundation · DEV candidate**

Larissa helps a REDCap administrator answer three questions after a change. Which installation did we examine? What did each check establish? What still needs local evidence?

This is Rigby’s Cloud’s independent approach to verification. Each institution defines its intended use, decides which risks matter and retains responsibility for validation and release decisions. A site can use Larissa entirely within its own REDCap installation. No shared test repository, external account, network connection to another institution or regulatory framework is required.

## Plan the review around risk

1. **Define the change.** Record the intended REDCap release, affected workflows, environment and a non-sensitive local change reference. Identify which components sit outside REDCap, including identity providers, mail delivery and storage.
2. **State the expectation before testing.** Give each local requirement a reference and a measurable outcome. For a release check, decide whether the task is to identify the running release or to compare it with a specific target.
3. **Prioritize by consequence.** Consider what a failure could do to participant safety, confidentiality, data integrity or availability. Check access restrictions and the integrity of the installation before relying on workflow results. Record why any affected function is excluded.
4. **Choose evidence that answers the question.** A configuration value may narrow the scope of a manual test. A critical workflow can still require a demonstration in an isolated test project. Record any remaining gap even when the related technical check passes.

Larissa does not assign risk scores. The site chooses the scope and documents its rationale outside the module.

## Choose an evidence method

| Method | Question it answers | Example and boundary |
|---|---|---|
| Automated observation | What can the module read? | With no target, the installed REDCap version is a reading. The site has made no release judgment. |
| Automated verification | Does a specific observation meet a stated expectation? | Comparing the installed version with an explicit target checks equality. A match says nothing about outstanding patches or workflow behavior. |
| Manual verification | Can a person demonstrate the required behavior? | For `profile/SVC-4`, a designated tester can document delivery to an approved DEV mailbox. Keep address details and message contents out of the evidence. |
| Documentary evidence | Which controlled record supports the conclusion? | For `profile/SVC-3`, review an authorized job history against the expected schedule. Record a sanitized reference, time window and conclusion. |

Larissa executes the two automated methods. Deferred service entries indicate the method a site can use to close a gap independently. Their automated status remains **Not Verified**. Administrators manage manual work and supporting documents through their own procedures.

## Keep three questions separate

| Subject | Evidence available | Limits |
|---|---|---|
| The external module | **Verify module** examines package consistency, host prerequisites, evidence handling and report generation. | Independently confirm the release digest, host access rules, real downloads and retention. A matching file hash cannot establish correct behavior. |
| The local REDCap installation | The dashboard and profiles examine configuration, runtime signals and a fixed database connectivity probe. | Results describe the request and the responding web node. Check other nodes, upstream TLS, clock accuracy and service behavior separately where relevant. |
| A study or business process | The site can use synthetic cases and its own workflow records. | Larissa neither opens project data nor runs project tests. A separate test plan must cover applicable permission boundaries, calculations, exports and audit history. |

## Trace a requirement to evidence

Use the **scoped check ID** when referring to a result. For example, `review/ENV-03` checks the time zone, while `profile/ENV-03` checks database connectivity. A shared fact name can explain why two checks examine the same setting. Counting both does not extend coverage.

Each `requirement_key` is a stable local placeholder for a future mapping. A site can link that key to its own requirement reference in a separate record. Larissa does not import requirements, adjudicate their coverage or certify that a published test suite has been completed.

For each requirement, keep the expected outcome, risk rationale, evidence method, check or procedure ID, document or run reference, result, limitation and follow-up together. For example, a site might record the following two requirements.

| Example local reference | Expected outcome | Evidence to collect | Remaining work |
|---|---|---|---|
| SITE-01 | The running REDCap release matches the change record. | Compare `review/ENV-01` with the specified target. Retain the report and the applicable change record revision. | Investigate any mismatch. An unset target leaves the policy question open. |
| SITE-02 | Authorized users can sign in and end a session. | `profile/SEC-01` can identify a recognized authentication method. Link a separate DEV sign-in and sign-out procedure. | Record the actual session behavior. A recognized authentication method alone cannot demonstrate enforcement. |

These examples contain no executed results.

## Interpret and retain the report

JSON, CSV and printable HTML represent the same run. A repeat export does not create a new test. A retest creates a new run. Preserve the original evidence, since review reminders or historical context can change at export.

| New report fields | How to read them |
|---|---|
| `document_id`, `evidence_reference`, `scope` | The stable ID combines `LAR-REVIEW-`, `LAR-PROFILE-` or `LAR-SELF-` with the run ID. The evidence reference pairs the scope and run ID. |
| `document_revision`, `document_status` | Revision **1** and **For review** describe the document. A later run has its own ID. |
| `environment_label`, `instance_alias`, `started_utc` | These identify the operator-labelled environment and the run’s start time. |
| `redcap_version`, `module_version`, `library_version` | These identify the installed REDCap release, Larissa release and relevant test library. Libraries can have distinct versions. |
| `verification_method`, `requirement_key`, `display_status`, `status` | Each result distinguishes the evidence method, local mapping key, human-readable label and raw status. |

New profile and self-check snapshots retain these fields. Archived profile runs from before v0.3.5 keep their original format. Dashboard reports use the original observations and expectations. An upgrade does not migrate historical logs.

- Read the expected result, actual value, method and limitation alongside the status. A **Pass** applies only to the stated criterion. **Warning** calls for review. **Fail** records a definite mismatch. **Error** means execution failed.
- **Not Verified** means the required evidence was unavailable or the check was deferred. **Not Applicable** means no criterion applies to that result. Neither counts as a pass.
- **Observed** is a display label. A readable REDCap release without a target, the profile PHP version and a recognized authentication method retain the raw status **Pass** for detection alone. An optional extension or service flag observed without a site requirement retains **Not Applicable**. These observations carry no policy verdict. The dashboard PHP check separately compares the runtime to the module minimum.
- Retain the report with the site label, installed versions, test library version, UTC execution time, baseline ID where relevant and independent release receipt. Keep the review record in controlled local storage. An operator-entered alias does not authenticate a host. A checksum cannot establish reviewer identity or recover a deleted log.

Investigate discrepancies and record their effect, action taken and retest reference. Document any unresolved gap and the site’s decision separately. Larissa does not issue approvals, electronic signatures, certificates or compliance determinations.

## Scope of this release

The DEV candidate supplies read-only checks, comparison runs and local evidence exports. Requirements management, automated coverage analysis and a broader system inventory remain future work. It provides no remote execution, project automation, infrastructure backup or snapshot controls.

## Optional reading

- [Baker et al., *Consortium-driven rapid software validation for Research Electronic Data Capture (REDCap)*](https://doi.org/10.1017/cts.2024.671) describes shared feature testing and the need for site-specific gap analysis.
- [Cheng et al., *Supporting rapid innovation in research data capture and management*](https://doi.org/10.1093/jamia/ocaf073) describes the REDCap External Module Framework and its governance.

These papers provide context. Larissa runs independently of the authors’ institutions and does not distribute or execute their validation packages.
