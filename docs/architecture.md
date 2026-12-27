# Architecture · v0.7.2

Larissa runs in a single REDCap installation. The six page scripts enter the same controller. It requires a valid module instance and checks authentication, system context, module enablement and super-user status before handling the request. `lib/Controller.php` builds local Framework URLs and handles protected forms. REDCap validates the native form token. Neither validation page provides an execution endpoint.

## Request and evidence flow

One method allowlist guards the six page routes. The framework verifies native form tokens. Larissa rejects missing tokens, cross-origin submissions indicated by Fetch Metadata, and uploaded files before reading evidence. The authenticated AJAX hook shares the dashboard run handler. The controller loads the dashboard renderer on demand. A common download helper applies the filename, content type and content security policy to exports. Framework URLs are decoded before the path and query are extracted. The controller escapes them at the HTML boundary and keeps requests on the current origin. A successful native run sends a 303 and a link to the saved result. Missing framework context yields a visible 403 without disclosing evidence.

Dashboard, profile and validation HTML open inline in the same tab. The preview adds a screen-only return link at delivery time. The report renderers keep their original evidence and identifiers. Only the same origin may frame previews. Scripts and form submissions are blocked in the reports. JSON and CSV remain attachments.

The report selector reads each bounded history once. The profile adapter validates each digest and source ID before reducing that snapshot to a menu entry or selected evidence. A retained ID outside the window uses a bounded lookup. A second match makes it ambiguous. Missing original baselines remain visible as comparison gaps. Dashboard runs can share an identical validated definition array within one request. Results, context and expectations are still checked on every run.

The packet builder indexes the selected check mappings, evidence and technical conflicts once. A requirement or plan edit is assessed before the new snapshot is appended. The revision head and saved payload are checked again during storage. The menu, requirement forms and printable views reuse the same selection and assessment. Request-local caches contain only static definitions or fields from that view. Historical exports read the stored packet without consulting the current check catalogue.

## First-use setup

A dashboard GET reads the labels and suggests a random `Site-` alias with ten hexadecimal digits if the alias is missing. The suggestion is transient. A missing stage requires an explicit choice because the [framework methods](https://github.com/vanderbilt-redcap/external-module-framework-docs/blob/main/methods/README.md#framework-methods) provide no reliable five-stage classification. Neither label is derived from the URL, host, account or project.

**Save and verify system** uses the protected run form. Setup can populate only the missing `larissa-environment` and `larissa-site-code` module settings through `setSystemSetting`. Setup rejects a matching packet, requirements revision or matching site in the loaded dashboard and profile histories. These checks are bounded by the existing retention and query limits. It checks the saved labels before verification. A site with both labels skips setup. Manage existing labels in module settings. Setup writes and evidence events are separate operations. After an interruption check both settings and retained history before retrying.

## System verification

The dashboard asks `lib/SystemVerification.php` for a bounded plan. It streams validated profile snapshots, reads recent site-specific revision headers and retains only the latest matching candidate during a GET. A digest binds the next action to the review context, profile head, service and extension policy, selected baseline and both archive heads. The controller checks the dashboard head separately. The digest detects stale forms. It carries no authorization.

The explicit POST rebuilds the plan, checks cooldowns, uses one scalar result for both database checks, then confirms dashboard, self and full-profile entries through the existing log adapters. Only retained evidence goes to `Packet::build`. The packet is the fourth and last event. A combined profile has a `system_review` link, so a missing packet excludes it from automatic selection. There is no write transaction spanning the native log events. Successful independent source receipts survive failures.

The dashboard lists the latest five system captures from recent packet headers, with earlier entries available on demand. It verifies the latest packet before displaying its totals and extracts changes from the stored full-profile comparison. The next proposed baseline is separate from that historical reference. Self-checks use profile history from the same site only. The two report buttons send a site, packet ID and view through the protected reports route. That route reads and verifies one whole packet. It never reselects baselines, executes probes or loads current requirement definitions.

## Verification paths

- The dashboard’s **Advanced tools** section uses `Checks`, `History` and `Review` for the nine-check cycle. `Report` derives evidence fields from the stored run. Historical review reminders can reflect the current export context.
- Verification profiles use `Console`, `Runs`, `Library`, `SelfCheck`, `Store` and `Report` in the profiles directory. Module self-verification has its own checks and shares the protected POST, cooldown, history and export path. The log adapter confirms each saved digest by reading the snapshot back. Earlier compatible profile snapshots retain their original export format.
- `lib/Evidence.php` defines native document metadata, mapping keys, methods and display status. A dashboard ID such as `review/ENV-03` identifies a different check from `profile/ENV-03`. The `self/` prefix identifies module checks. The shared fact identifies overlapping readings across sources.

## Automated checks

The profile library registers fixed definitions from `Branching.php`, `Framework.php` and `Functions.php`. An authorized profile or Verify System POST runs the selected evaluators. The `logic` scope selects the fourteen `OQ-` IDs. The operational and full scopes include them automatically. The framework receives in-memory arrays and scalars through the existing host object. Branching rules and expectations live in separate constants. The evaluator accepts only the fixed numeric comparisons and OR combinations in the fixture. Inputs never come from a request, file upload or project.

The existing profile result carries the procedure, case IDs, expected and actual results, duration and check revision. The packet reader freezes each automated test's name, group and procedure. The report views group those retained rows independently of requirement mappings. Printing and reopening a packet require no evaluator calls. The profile fingerprint includes the registered definitions and check revisions.

## Validation workspace

The Control Center links **Validation Requirements** and **Validation Reports** use the same components in `validation/`. Each request follows the same authentication and site rules. The active environment and non-sensitive alias come from the module settings. A site must set both before retaining local revisions. Relabel database clones before use because copied labels cannot distinguish two hosts.

| Component | Responsibility |
|---|---|
| `Portal.php` | Routes a fixed set of form actions. Selects the site, library revision, available runs and comparisons. A saved packet opens directly from the archive with its original associations. |
| `Workspace.php` and `workspace.css` | Render the administrator forms, searches, coverage counts, gaps and history. Filters narrow the visible list. Qualification scope determines which requirements appear in the assessment. |
| `Library.php` | Validates the plan, requirement IDs, check mappings, procedures, external reference codes and local review data. A save creates a new revision. `examples.json` is a separate, read-only template with 15 unapproved examples. |
| `LocalEvidence.php` | Records original procedure outcomes and separate applicability decisions in the next library snapshot. Compares the active change, scope, release and baseline with the stored context. The server resolves provenance from validated selections. |
| `EvidenceReader.php` | Reads existing dashboard, profile and self-verification snapshots. Normalizes provenance, expected and actual values, raw and display statuses, methods, limitations, scoped IDs and mapping keys. The current check catalogue is available for authoring. |
| `Packet.php` | Joins one library revision to zero or more selected runs. Evaluates requirements and gaps once, counts coverage and separates technical comparisons from edits to criteria. Supplies a shared register of unresolved requirements, current technical findings and missing comparisons to the Control Center, summary, change report and exports. |
| `Review.php` | Builds a read-only review of the selected scope, recorded risks, control gaps and earlier issues. Uses the same assessed rows and findings as the rest of the packet. Adds no storage calls, check execution or judgments about closure. |
| `Printer.php`, `print.css` and `Export.php` | Render the eight documents, evidence appendix and complete packet from one assessment. JSON and CSV include the reconciliation context. Browser printing provides US Letter PDF output. |
| `Archive.php` | Appends and reads site-specific library revisions and packet snapshots through native External Module logs. |

A packet can use one current run per source. They must share the explicit site and REDCap version. An optional baseline belongs to the primary source. The original recorded baseline takes precedence for an existing comparison. A previous library revision supplies a separate comparison of local criteria. Reviewing, previewing and exporting execute no checks. A new report can interpret an old run using a different library revision without writing to the run.

An automatic requirement pass is limited to a reviewed, exact IQ technical criterion backed by matching automated verification results. Detection alone cannot qualify a workflow. Repeated technical facts do not earn duplicate credit. Local manual verification and documentary review require institutionally retained evidence. Larissa stores only the bounded result, procedure information and reference codes supplied by the administrator. It accepts no evidence uploads. Review status records local follow-up and confers no release authority.

## Persistence and deployment

An explicit save appends a **Larissa requirements revision** or **Larissa validation packet** event. A saved packet includes its requirement definitions, normalized evidence, assessed rows, comparisons, document IDs and revision. Subsequent exports of that packet use those stored results. A new preview uses the operator’s current selection. The [validation model](validation-model.md) describes storage and retention in detail.

The adapters use bounded log queries and read back saved events for verification. Revision checks reject stale saves. Use one editor at a time. Checksums support integrity checks but cannot recover a deleted record or identify a reviewer. Preserve controlled exports before native log expiry or a version switch. The new events require no project tables or migration of prior verification evidence.

Deploy only the versioned module ZIP. The offline verifier checks the extracted tree without executing Larissa. The development mock uses synthetic facts and its own repository. The command-line packet fixture exercises the production reporting classes using fictional inputs. Neither establishes live compatibility. See the [DEV validation strategy](validation-strategy.md) and [methodology](methodology.md). External services, project testing, scheduled execution, remote commands and infrastructure operations remain outside the module.
