# Larissa v0.3.5 · Offline verification

**Validation Foundation · DEV candidate · 22 December 2026**

The packaged module was tested on Linux using PHP CLI 8.4.28, with synthetic inputs, a framework test double and a loopback HTTP mock. There was no live REDCap installation, research project, institutional login, production database or external service involved. See BUILD.md in the development archive for reproduction steps.

| Check | Result |
|---|---|
| Reproducible build | Two builds produced the same ZIP and manifest digests. The single top-level folder contains 25 payload files plus the manifest. |
| Extracted module preflight | 20 PHP files parsed. The simulated 17.3.5 host produced zero holds and zero review items. 17.3.4 correctly triggered a hold. Omitting the release explicitly skipped that comparison. |
| Host double | 732 assertions passed in each of five scenarios covering REDCap 17.3.5, 17.3.34, 17.3.35, 18.1.2 and an unavailable release. These are repeated assertions across environments, not distinct validation tests. |
| Release comparison | A readable release with no target displayed Observed. An explicit match displayed Pass. A mismatch displayed Warning. An unavailable release remained Not Verified. Dashboard, profile, human-readable log summary and printable headings were checked. |
| Evidence | JSON, CSV and printable HTML retained the same document identity for each new run. Dashboard, profile and self-check results covered 51 unique mapping keys across overlapping scopes. Changing local settings after a run left stored results unchanged. All four deferred services remained Not Verified. |
| Upgrade | The v0.3.4 package created synthetic dashboard and profile logs. The v0.3.5 package reopened both after a simulated host and policy change, exported all formats and preserved the original target, mismatch, versions and saved profile checksum. |
| Local safety checks | Authorization guards, expired or missing evidence, readback failures, cooldowns, site isolation, retained lookup and archive corruption were exercised with doubles. Release integrity tests included missing, modified and extra files, symlinks and incorrect references. |
| HTTP mock | The packaged profile code passed a local mock trial covering a rejected nonce, cooldown, fresh-session baseline retrieval, three simulated regressions and all three export formats. |

## Local test receipts

- Deployment ZIP SHA-256 is `6b6498cca8743b1d0ce8afb924c42567d78e29b2ff75022a2806ae7f678abeee`.
- Manifest SHA-256 is `e77861f13722cb7e96d1423c4d55129fad0e54a44f2d2b9f6d9d5b0e2ae70720`.

These local build values support reproducibility. Authenticate the receipt independently before using the manifest digest as a trusted reference.

## Outstanding site work

All 12 rows in the DEV checklist start as **Not Verified**. Confirm the local REDCap security scan, framework authentication and CSRF enforcement, effective browser behavior, module log retention, node and proxy behavior, downloads, printing and rollback. This record contains no validation approval or compliance determination.
