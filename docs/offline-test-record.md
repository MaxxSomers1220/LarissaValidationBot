# REDCap Validation and Verification v0.7.0 · Offline test record

This DEV candidate was exercised with synthetic inputs on Linux using PHP CLI 8.4.28. The REDCap host, module logs and scalar database result were simulated. No live REDCap DEV instance, patient information, study data or institutional records were used. See [BUILD.md](../BUILD.md) for the commands.

| Exercise | Observed offline result |
|---|---|
| Deployment | Two builds produced matching ZIP and manifest digests. The archive contains a single `larissa_v0.7.0` folder with 46 payload files and one manifest. There are no mock, test or development tools in it. |
| Static preflight | All 37 packaged PHP files parsed. Zero holds and zero review items with a simulated minimum version of 17.3.5. Six negative integrity checks and three version mismatch tests passed. |
| Host scenarios | 1,048 assertions passed in each of the four simulated REDCap scenarios for 17.3.5, 18.1.2, 17.3.34 and 17.3.35 on the extracted ZIP. The unavailable release scenario passed 1,007 assertions. The scenarios share test cases. |
| Branching logic | All 18 synthetic cases matched the fixed plan. Changing the threshold to strict greater-than in memory failed only QA-09-2 at exactly 100.00. Removing the final OR term failed QA-18-6. Unknown predicates were rejected. |
| Framework and evidence functions | Checkbox extraction, integer validation, HTML encoding, field-name sanitization and integer-to-string conversion passed against simulated framework implementations. The negative cases checked corrupted or missing results, exceptions and redaction. Larissa executed its own export, integrity, release status and change classification checks. |
| Verify System | One authorized action produced 65 scoped results across three source events and one saved packet. Both views used one scalar query result. Stale forms, relabelled history, damaged packets, missing baselines, incomplete saves and shared cooldowns were exercised. Replay required one packet read per export. The original JSON remained unchanged after later runs and edits. |
| Independent challenge | All 37 [offline challenge](independent-qualification.md) assertions passed. Two synthetic helper regressions were identified through the packaged forms. Both reports contained the original baseline and consistent results in HTML, JSON and CSV. Human qualification remains outstanding. |
| Change analysis | All 42 group and comparison assertions passed. The full-profile baseline stayed fixed through two post-upgrade checks. A new pre-upgrade run reset the reference. A missing original did not trigger silent substitution. |
| Qualification rehearsal | The protected profile route produced fourteen passes with the reference host double. Removing code 3 in the comparison double caused one regression, with thirteen unchanged checks. OQ, VSR and CHG used retained results, including unmapped checks. A supporting workflow mapping received zero automatic credit. Saved results reopened after simulated source expiry. The standalone mock HTTP comparison and all three exports passed. |
| Authorization and behavior | Direct, unprivileged, unauthenticated, project, record, cross-site and missing-token requests were rejected. No new probe ran during administration, preview or export. File submissions and unknown mappings were rejected. Native CSRF token validation still requires the host. |
| Native evidence | Dashboard, profile and self-verification checks, access guards, cooldown, pre/post baseline comparisons, damaged archives and release integrity suites passed. Synthetic logs created using v0.3.4, v0.3.5, v0.3.6, v0.4.0, v0.4.1, v0.5.0, v0.6.0 and v0.6.1 retained their original expectations, profile checksums, identifiers and historical export formats. |
| Requirements and reports | 267 separate model and document assertions passed. They cover mappings, many-to-many evidence, observations, duplicates, changes, manual evidence, missing work, revisions, cross-site rejection, document controls and reconciliation. |
| Change reassessment | 244 additional offline assertions passed. The old TEST-001 Pass now receives zero credit under TEST-002 without a retest or documented reuse. Scope, release, baseline, procedure, date, reviewer, reference and attribution checks passed. The VSR and standalone change report both show OQ-AUDIT, DEV-123 and selected unmapped technical findings. |
| Inspection rehearsal | 97 additional assertions passed for the [six-requirement exercise](inspection-rehearsal.md). DEV-107, the original failed result, controlled retest and missing owner are now traceable. The nine HTML, JSON and CSV files matched a second generation byte for byte. |
| Upgrade replay | Separate PHP processes captured and reopened synthetic v0.4.0, v0.4.1, v0.5.0, v0.6.0 and v0.6.1 library and packet logs. JSON and CSV bytes and printable text were unchanged across all ten views for all five versions. Bound same-cycle passes retained credit. Unbound or different-cycle passes were historical until explicit reassessment. |
| Revision storage | Explicit saves round-tripped through the log double. A 90-requirement snapshot spanned multiple parts. Older lookup worked beyond 50 revisions. Tests caught stale saves, conflicting current observations, corrupt content, unexpected revision sequences and truncated receipts. The original packet JSON was unchanged after later edits and source log expiry. |
| Offline fixture | DemoLab has 15 applicable requirements, nine simulated current dashboard results, eight verified technical criteria, one Not Verified and six Not Run. The VSR identifies seven unresolved requirements and says validation evidence remains incomplete. JSON, CSV and HTML reconcile. |
| US Letter layout | The original 15-requirement example used 13 pages, including three pages of change control and a two-page summary. The six-requirement upgrade rehearsal used 16 pages, including four pages of change control and a three-page summary. The separate change exercise used three pages and the long-text case used 23 pages. The automated qualification rehearsal produced a 14-page packet and two pages each for OQ, VSR and CHG. Automatic first, change and retest packets each used 20 pages. Their standalone change reports used three, four and four pages respectively. Word bounds, overlaps, running headers, footers and key text passed with WeasyPrint 70, PyMuPDF and DejaVu Sans. Browser printing remains a DEV check. |

## Performance

The [CLI benchmark](../tools/benchmark.php) used 25 dashboard runs, 26 full profile runs and 100 requirements with five mappings each. The selected profile referred to a baseline outside the 25-entry history window. Each operation used one warm-up and eleven measured repetitions. Memory figures show the highest additional PHP allocations above each warm starting level. Real host timings will vary. The comparison includes the additional check definitions and reporting fields.

| Workload | Median ms, 0.6.1 → 0.7.0 | Peak KiB, 0.6.1 → 0.7.0 | Native log reads, 0.6.1 → 0.7.0 |
|---|---:|---:|---:|
| Profiles | 8.56 → 8.68 | 3,793 → 3,983 | 1 → 1 |
| Validation Requirements | 12.43 → 13.27 | 1,027 → 1,027 | 5 → 5 |
| Validation Reports | 12.18 → 16.19 | 1,051 → 1,051 | 5 → 5 |
| Selected comparison as JSON | 14.56 → 14.72 | 3,069 → 3,221 | 6 → 6 |
| CSV from an assembled packet | 8.74 → 10.26 | 915 → 944 | 0 → 0 |

The compressed deployment archive grew from 145,577 to 158,519 bytes. The benchmark measured the advanced workspace and profile paths. The dashboard separately reads the latest system packet to verify its summary. No requests in the benchmark wrote evidence or ran a database probe.

## Local release receipt

- ZIP SHA-256 `663d0365c4be822fdd69649d82fa2c3f747ade57140c55c5c8a413a91d9c2293`
- Manifest SHA-256 `8f0c7acee4cb430a7259d2f7a5807e6e88929982cc94a0737f1d445a3230dd82`

Independently verify the receipt before using the manifest digest as a trusted reference. Keeping the receipt in the development tree avoids changing the deployment contents.

## Outstanding on DEV

The 42 [DEV checklist](DEV-checklist.csv) activities start **Not Verified** for this build. Successful local testing of an earlier build was reported separately. This candidate is based on repository commit `dc785f5` and does not include any unshared site changes. Run REDCap’s native security scanner, confirm real authentication and CSRF behavior, assess log field limits and retention, verify each node and test PDF output in the institution’s supported browsers. Check the version switch and rollback using controlled synthetic material. Use one editor at a time. These offline checks do not constitute validation approval or release authorization.
