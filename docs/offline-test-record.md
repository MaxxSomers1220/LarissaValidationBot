# REDCap Validation and Verification v0.6.1 · Offline test record

This DEV candidate was exercised with synthetic inputs on Linux using PHP CLI 8.4.28. The REDCap host, module logs and scalar database result were simulated. No live REDCap DEV instance, patient information, study data or institutional records were used. See [BUILD.md](../BUILD.md) for the commands.

| Exercise | Observed offline result |
|---|---|
| Deployment | Two builds produced matching ZIP and manifest digests. The archive contains a single `larissa_v0.6.1` folder with 45 payload files and one manifest. There are no mock, test or development tools in it. |
| Static preflight | All 36 packaged PHP files parsed. Zero holds and zero review items with a simulated minimum version of 17.3.5. Six negative integrity checks and three version mismatch tests passed. |
| Host scenarios | 991 assertions passed per scenario on the extracted ZIP. Scenarios used REDCap 17.3.5, 18.1.2, 17.3.34, 17.3.35 and an unavailable release. The scenarios share test cases. |
| Branching logic | All 18 synthetic cases matched the fixed plan. Changing the threshold to strict greater-than in memory failed only QA-09-2 at exactly 100.00. Removing the final OR term failed QA-18-6. Unknown predicates were rejected. |
| Framework and evidence functions | Checkbox extraction, integer validation and HTML encoding passed against simulated framework implementations. The negative cases checked corrupted or missing results, exceptions and redaction. Larissa executed its own export, integrity, release status and change classification checks. |
| Qualification rehearsal | The protected profile route produced twelve passes with the reference host double. Removing code 3 in the comparison double caused one regression, with eleven unchanged checks. OQ, VSR and CHG used retained results, including unmapped checks. A supporting workflow mapping received zero automatic credit. Saved results reopened after simulated source expiry. The standalone mock HTTP comparison and all three exports passed. |
| Authorization and behavior | Direct, unprivileged, unauthenticated, project, record, cross-site and missing-token requests were rejected. No new probe ran during administration, preview or export. File submissions and unknown mappings were rejected. Native CSRF token validation still requires the host. |
| Native evidence | Dashboard, profile and self-verification checks, access guards, cooldown, pre/post baseline comparisons, damaged archives and release integrity suites passed. Synthetic logs created using v0.3.4, v0.3.5, v0.3.6, v0.4.0, v0.4.1, v0.5.0 and v0.6.0 retained their original expectations, profile checksums, identifiers and historical export formats. |
| Requirements and reports | 267 separate model and document assertions passed. They cover mappings, many-to-many evidence, observations, duplicates, changes, manual evidence, missing work, revisions, cross-site rejection, document controls and reconciliation. |
| Change reassessment | 244 additional offline assertions passed. The old TEST-001 Pass now receives zero credit under TEST-002 without a retest or documented reuse. Scope, release, baseline, procedure, date, reviewer, reference and attribution checks passed. The VSR and standalone change report both show OQ-AUDIT, DEV-123 and selected unmapped technical findings. |
| Inspection rehearsal | 97 additional assertions passed for the [six-requirement exercise](inspection-rehearsal.md). DEV-107, the original failed result, controlled retest and missing owner are now traceable. The nine HTML, JSON and CSV files matched a second generation byte for byte. |
| Upgrade replay | Separate PHP processes captured and reopened synthetic v0.4.0, v0.4.1, v0.5.0 and v0.6.0 library and packet logs. JSON and CSV bytes and printable text were unchanged across all ten views for all four versions. Bound same-cycle passes retained credit. Unbound or different-cycle passes were historical until explicit reassessment. |
| Revision storage | Explicit saves round-tripped through the log double. A 90-requirement snapshot spanned multiple parts. Older lookup worked beyond 50 revisions. Tests caught stale saves, conflicting current observations, corrupt content, unexpected revision sequences and truncated receipts. The original packet JSON was unchanged after later edits and source log expiry. |
| Offline fixture | DemoLab has 15 applicable requirements, nine simulated current dashboard results, eight verified technical criteria, one Not Verified and six Not Run. The VSR identifies seven unresolved requirements and says validation evidence remains incomplete. JSON, CSV and HTML reconcile. |
| US Letter layout | The original 15-requirement example used 13 pages, including three pages of change control and a two-page summary. The six-requirement upgrade rehearsal used 16 pages, including four pages of change control and a three-page summary. The separate change exercise used three pages and the long-text case used 23 pages. The automated qualification rehearsal produced a 14-page packet and two pages each for OQ, VSR and CHG. Word bounds, overlaps, running headers, footers and key text passed with WeasyPrint 70, PyMuPDF and DejaVu Sans. Browser printing remains a DEV check. |

## Cleanup and performance

The same [CLI benchmark](../tools/benchmark.php) exercised both extracted packages on this machine. It created 25 dashboard runs, 26 full profile runs and 100 requirements with five mappings each. The selected profile referred to a baseline outside the 25-entry history window. Each operation used one warm-up and eleven measured repetitions. The times below are medians, and the memory figures are the highest additional PHP allocations above each warm starting level. Real REDCap, database and browser timings will vary.

| Workload | Median ms, 0.6.0 → 0.6.1 | Peak KiB, 0.6.0 → 0.6.1 | Native log reads, 0.6.0 → 0.6.1 |
|---|---:|---:|---:|
| Profiles | 16.17 → 10.40 | 3,785 → 3,793 | 1 → 1 |
| Validation Requirements | 25.99 → 15.62 | 6,353 → 1,027 | 5 → 5 |
| Validation Reports | 28.38 → 14.76 | 6,353 → 1,051 | 5 → 5 |
| Selected comparison as JSON | 69.58 → 18.46 | 12,933 → 3,069 | 9 → 6 |
| CSV from an assembled packet | 26.04 → 10.81 | 903 → 915 | 0 → 0 |

- Only selected evidence and the baseline were expanded. Tests counted two source history reads with a recent baseline and three for an older one. Missing originals remained explicit gaps. Invalid aliases, duplicates in a history window and ambiguous older lookups failed closed. A separate test loaded each route in a fresh PHP process.
- The requirements page went from 176,150 to 110,294 bytes. The reports page went from 184,073 to 118,217 bytes. One protected form per list replaces a form per requirement. The JSON and CSV response sizes stayed at 1,067,911 and 895,004 bytes respectively in this scenario. No measured request wrote evidence or ran a database probe.
- The compressed ZIP went from 145,802 to 145,577 bytes. Packaged PHP, JavaScript and CSS together increased from 337,327 to 340,963 bytes, including the export helper and integrity guards. The superseded staging tree removed from source included 15 files and 51,163 bytes. Neither ZIP included it.
- No usage telemetry was collected. Existing administrator workflows, archived evidence readers, fixed verification checks and all report formats were retained. The v0.6.0 and v0.6.1 profile fingerprints matched.

## Local release receipt

- ZIP SHA-256 `88c27757bd68579f7544dde03abc5e04d2aa47ceb392c7ec1ee499242b28d497`
- Manifest SHA-256 `c35e38a5c43319770d9ab466df9c9eabe0765dcbc9fe82294ae303d70b9f4413`

Independently verify the receipt before using the manifest digest as a trusted reference. Keeping the receipt in the development tree avoids changing the deployment contents.

## Outstanding on DEV

The 37 [DEV checklist](DEV-checklist.csv) activities start **Not Verified** for this build. Successful local testing of an earlier build was reported separately. This candidate is based on repository commit `deb9b0a` and does not include any unshared site changes. Run REDCap’s native security scanner, confirm real authentication and CSRF behavior, assess log field limits and retention, verify each node and test PDF output in the institution’s supported browsers. Check the version switch and rollback using controlled synthetic material. Use one editor at a time. These offline checks do not constitute validation approval or release authorization.
