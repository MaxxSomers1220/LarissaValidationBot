# REDCap Validation and Verification v0.6.0 · Offline test record

This DEV candidate was exercised with synthetic inputs on Linux using PHP CLI 8.4.28. The REDCap host, module logs and scalar database result were simulated. No live REDCap DEV instance, patient information, study data or institutional records were used. See [BUILD.md](../BUILD.md) for the commands.

| Exercise | Observed offline result |
|---|---|
| Deployment | Two builds produced matching ZIP and manifest digests. The archive contains a single `larissa_v0.6.0` folder with 44 payload files and one manifest. There are no mock, test or development tools in it. |
| Static preflight | All 35 packaged PHP files parsed. Zero holds and zero review items with a simulated minimum version of 17.3.5. The release verifier also passed six negative tests. |
| Host scenarios | 961 assertions passed per scenario on the extracted ZIP. Scenarios used REDCap 17.3.5, 18.1.2, 17.3.34, 17.3.35 and an unavailable release. The scenarios share test cases. |
| Branching logic | All 18 synthetic cases matched the fixed plan. Changing the threshold to strict greater-than in memory failed only QA-09-2 at exactly 100.00. Removing the final OR term failed QA-18-6. Unknown predicates were rejected. |
| Framework and evidence functions | Checkbox extraction, integer validation and HTML encoding passed against simulated framework implementations. The negative cases checked corrupted or missing results, exceptions and redaction. Larissa executed its own export, integrity, release status and change classification checks. |
| Qualification rehearsal | The protected profile route produced twelve passes with the reference host double. Removing code 3 in the comparison double caused one regression, with eleven unchanged checks. OQ, VSR and CHG used retained results, including unmapped checks. A supporting workflow mapping received zero automatic credit. Saved results reopened after simulated source expiry. The standalone mock HTTP comparison and all three exports passed. |
| Authorization and behavior | Direct, unprivileged, unauthenticated, project, record, cross-site and missing-token requests were rejected. No new probe ran during administration, preview or export. File submissions and unknown mappings were rejected. Native CSRF token validation still requires the host. |
| Native evidence | Dashboard, profile and self-verification checks, access guards, cooldown, pre/post baseline comparisons, damaged archives and release integrity suites passed. Synthetic logs created using v0.3.4, v0.3.5, v0.3.6, v0.4.0, v0.4.1 and v0.5.0 retained their original expectations, profile checksums, identifiers and historical export formats. |
| Requirements and reports | 267 separate model and document assertions passed. They cover mappings, many-to-many evidence, observations, duplicates, changes, manual evidence, missing work, revisions, cross-site rejection, document controls and reconciliation. |
| Change reassessment | 244 additional offline assertions passed. The old TEST-001 Pass now receives zero credit under TEST-002 without a retest or documented reuse. Scope, release, baseline, procedure, date, reviewer, reference and attribution checks passed. The VSR and standalone change report both show OQ-AUDIT, DEV-123 and selected unmapped technical findings. |
| Inspection rehearsal | 97 additional assertions passed for the [six-requirement exercise](inspection-rehearsal.md). DEV-107, the original failed result, controlled retest and missing owner are now traceable. The nine HTML, JSON and CSV files matched a second generation byte for byte. |
| Upgrade replay | Separate PHP processes captured and reopened synthetic v0.4.0, v0.4.1 and v0.5.0 library and packet logs. JSON and CSV bytes and printable text were unchanged across all ten views for all three versions. Bound same-cycle passes retained credit. Unbound or different-cycle passes were historical until explicit reassessment. |
| Revision storage | Explicit saves round-tripped through the log double. A 90-requirement snapshot spanned multiple parts. Older lookup worked beyond 50 revisions. Tests caught stale saves, conflicting current observations, corrupt content, unexpected revision sequences and truncated receipts. The original packet JSON was unchanged after later edits and source log expiry. |
| Offline fixture | DemoLab has 15 applicable requirements, nine simulated current dashboard results, eight verified technical criteria, one Not Verified and six Not Run. The VSR identifies seven unresolved requirements and says validation evidence remains incomplete. JSON, CSV and HTML reconcile. |
| US Letter layout | The original 15-requirement example used 13 pages, including three pages of change control and a two-page summary. The six-requirement upgrade rehearsal used 16 pages, including four pages of change control and a three-page summary. The separate change exercise used three pages and the long-text case used 23 pages. The automated qualification rehearsal produced a 14-page packet and two pages each for OQ, VSR and CHG. Word bounds, overlaps, running headers, footers and key text passed with WeasyPrint 70, PyMuPDF and DejaVu Sans. Browser printing remains a DEV check. |

## Local release receipt

- ZIP SHA-256 `f19ddf4978d6f290f339cad6027045227d0355bd9142b27a58d37f98d9e9ad8d`
- Manifest SHA-256 `0935eb63dc8a0da9611e9bdd5f22dd1e83db8c1c9fea5b3111de4212ee536d8b`

Independently verify the receipt before using the manifest digest as a trusted reference. Keeping the receipt in the development tree avoids changing the deployment contents.

## Outstanding on DEV

The 37 [DEV checklist](DEV-checklist.csv) activities start **Not Verified** for this build. Successful local testing of an earlier build was reported separately. This candidate is based on repository commit `399049b` and does not include any unshared site changes. Run REDCap’s native security scanner, confirm real authentication and CSRF behavior, assess log field limits and retention, verify each node and test PDF output in the institution’s supported browsers. Check the version switch and rollback using controlled synthetic material. Use one editor at a time. These offline checks do not constitute validation approval or release authorization.
