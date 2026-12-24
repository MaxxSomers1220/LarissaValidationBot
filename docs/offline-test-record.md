# REDCap Validation and Verification v0.4.0 · Offline test record

This DEV candidate was exercised with synthetic inputs on Linux using PHP CLI 8.4.28. The REDCap host, module logs and scalar database result were simulated. No live REDCap DEV instance, patient information, study data or institutional records were used. See [BUILD.md](../BUILD.md) for the commands.

| Exercise | Observed offline result |
|---|---|
| Deployment | Two builds produced matching ZIP and manifest digests. The archive contains a single `larissa_v0.4.0` folder with 39 payload files and one manifest. There are no mock, test or development tools in it. |
| Static preflight | All 30 packaged PHP files parsed. Zero holds and zero review items with a simulated minimum version of 17.3.5. The release verifier also passed six negative tests. |
| Host scenarios | 838 assertions passed per scenario on the extracted ZIP. Scenarios used REDCap 17.3.5, 18.1.2, 17.3.34, 17.3.35 and an unavailable release. The scenarios share test cases. |
| Authorization and behavior | Direct, unprivileged, unauthenticated, project, record, cross-site and missing-token requests were rejected. No new probe ran during administration, preview or export. File submissions and unknown mappings were rejected. Native CSRF token validation still requires the host. |
| Native evidence | Dashboard, profile and self-verification checks, access guards, cooldown, pre/post baseline comparisons, damaged archives and release integrity suites passed. Synthetic logs created using v0.3.4, v0.3.5 and v0.3.6 retained their original expectations, profile checksums, identifiers and historical export formats. |
| Requirements and reports | 267 separate model and document assertions passed. They cover mappings, many-to-many evidence, observations, duplicates, changes, manual evidence, missing work, revisions, cross-site rejection, document controls and reconciliation. |
| Revision storage | Explicit saves round-tripped through the log double. A 90-requirement snapshot spanned multiple parts. Older lookup worked beyond 50 revisions. Tests caught stale saves, conflicting current observations, corrupt content, unexpected revision sequences and truncated receipts. The original packet JSON was unchanged after later edits and source log expiry. |
| Offline fixture | DemoLab has 15 applicable requirements, nine simulated current dashboard results, eight verified technical criteria, one Not Verified and six Not Run. The VSR identifies seven unresolved requirements and says validation evidence remains incomplete. JSON, CSV and HTML reconcile. |
| US Letter layout | The packet rendered to ten pages. Eight individual reports and the appendix rendered to one page each. A separate 19-page stress case exercised 51 mappings and long multiline notes. Automated word bounds, overlap and running header and footer checks passed using WeasyPrint 70, PyMuPDF and DejaVu Sans. Chromium printing was disabled by the workspace policy. The module uses printable HTML and has no PDF runtime dependency. |

## Local release receipt

- ZIP SHA-256 `1a324d84ec6139587dec9356aa8650dab5ce6f0a8a9c7b3d358641ee2ed19f0e`
- Manifest SHA-256 `e82708396c6998e6c8ef292e81464f1ec98c661afd067bea38d5228dac9296bc`

Independently verify the receipt before using the manifest digest as a trusted reference. Keeping the receipt in the development tree avoids changing the deployment contents.

## Outstanding on DEV

All 26 entries in the [DEV checklist](DEV-checklist.csv) remain **Not Verified**. Run REDCap’s native security scanner, confirm real authentication and CSRF behavior, assess log field limits and retention, verify each node and test PDF output in the institution’s supported browsers. Check the version switch and rollback using controlled synthetic material. Use one editor at a time. These offline checks do not constitute validation approval or release authorization.
