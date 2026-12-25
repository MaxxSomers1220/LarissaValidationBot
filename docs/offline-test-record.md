# REDCap Validation and Verification v0.4.1 · Offline test record

This DEV candidate was exercised with synthetic inputs on Linux using PHP CLI 8.4.28. The REDCap host, module logs and scalar database result were simulated. No live REDCap DEV instance, patient information, study data or institutional records were used. See [BUILD.md](../BUILD.md) for the commands.

| Exercise | Observed offline result |
|---|---|
| Deployment | Two builds produced matching ZIP and manifest digests. The archive contains a single `larissa_v0.4.1` folder with 40 payload files and one manifest. There are no mock, test or development tools in it. |
| Static preflight | All 31 packaged PHP files parsed. Zero holds and zero review items with a simulated minimum version of 17.3.5. The release verifier also passed six negative tests. |
| Host scenarios | 852 assertions passed per scenario on the extracted ZIP. Scenarios used REDCap 17.3.5, 18.1.2, 17.3.34, 17.3.35 and an unavailable release. The scenarios share test cases. |
| Authorization and behavior | Direct, unprivileged, unauthenticated, project, record, cross-site and missing-token requests were rejected. No new probe ran during administration, preview or export. File submissions and unknown mappings were rejected. Native CSRF token validation still requires the host. |
| Native evidence | Dashboard, profile and self-verification checks, access guards, cooldown, pre/post baseline comparisons, damaged archives and release integrity suites passed. Synthetic logs created using v0.3.4, v0.3.5, v0.3.6 and v0.4.0 retained their original expectations, profile checksums, identifiers and historical export formats. |
| Requirements and reports | 267 separate model and document assertions passed. They cover mappings, many-to-many evidence, observations, duplicates, changes, manual evidence, missing work, revisions, cross-site rejection, document controls and reconciliation. |
| Change reassessment | 244 additional offline assertions passed. The old TEST-001 Pass now receives zero credit under TEST-002 without a retest or documented reuse. Scope, release, baseline, procedure, date, reviewer, reference and attribution checks passed. The VSR and standalone change report both show OQ-AUDIT, DEV-123 and selected unmapped technical findings. |
| Upgrade replay | Two isolated PHP processes created and reopened synthetic v0.4.0 library and packet logs. Prior JSON and CSV remained byte-identical and printable text was unchanged. Two previous passes were historical in a fresh assessment. Documented reuse of just one restored credit only for that requirement. |
| Revision storage | Explicit saves round-tripped through the log double. A 90-requirement snapshot spanned multiple parts. Older lookup worked beyond 50 revisions. Tests caught stale saves, conflicting current observations, corrupt content, unexpected revision sequences and truncated receipts. The original packet JSON was unchanged after later edits and source log expiry. |
| Offline fixture | DemoLab has 15 applicable requirements, nine simulated current dashboard results, eight verified technical criteria, one Not Verified and six Not Run. The VSR identifies seven unresolved requirements and says validation evidence remains incomplete. JSON, CSV and HTML reconcile. |
| US Letter layout | The sample packet rendered to 11 pages. The change report used two pages. Seven other individual reports and the appendix rendered to one page each. A separate three-page change rehearsal demonstrated a historical result, one failure with a deviation and documented reuse. A 22-page stress case exercised 51 mappings and long multiline notes. Automated word bounds, overlap and running header and footer checks passed using WeasyPrint 70, PyMuPDF and DejaVu Sans. Browser-specific pagination still requires a DEV check. The module uses printable HTML and has no PDF runtime dependency. |

## Local release receipt

- ZIP SHA-256 `abf8cbc44e124d55f36f66fbcd913c2c79c01e1ca56e428d5406b9bba3f831ac`
- Manifest SHA-256 `ba2c870de443c6cfe21f329cd63df22a72b9e86c747ee3997be7431488dedfe4`

Independently verify the receipt before using the manifest digest as a trusted reference. Keeping the receipt in the development tree avoids changing the deployment contents.

## Outstanding on DEV

The 31 [DEV checklist](DEV-checklist.csv) activities start **Not Verified** for this build. Successful local testing of an earlier build was reported separately. This candidate is based on repository commit `3f5f841` and does not include any unshared site changes. Run REDCap’s native security scanner, confirm real authentication and CSRF behavior, assess log field limits and retention, verify each node and test PDF output in the institution’s supported browsers. Check the version switch and rollback using controlled synthetic material. Use one editor at a time. These offline checks do not constitute validation approval or release authorization.
