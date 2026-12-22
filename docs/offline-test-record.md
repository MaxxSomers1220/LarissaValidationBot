# REDCap Validation and Verification v0.3.6 · Offline verification

This display name update was tested with PHP CLI 8.4.28 on Linux using synthetic data and a framework test double. No live REDCap instance was used.

- The module listing and Control Center link use the descriptive title. The description keeps LARISSA and its expansion. Only those two display names changed in config.json.
- Tests checked the dashboard and profile headings, About text, Verify module button, and titles for printed dashboard, profile and self-verification reports.
- Each of five simulated host scenarios passed 745 assertions. These scenarios cover REDCap 17.3.5, 17.3.34, 17.3.35, 18.1.2 and an unavailable release.
- The original v0.3.4 and v0.3.5 packages created synthetic logs. Both sets remained readable with the same run references, original targets and saved profile checksums after a simulated upgrade to v0.3.6.
- The packaged module passed the CLI preflight with 20 PHP files, zero holds and zero review items at the stated minimum release. Profile, baseline, archive and integrity tests passed, including six negative package tests.
- Repeat builds produced identical ZIP and manifest checksums.

The local deployment ZIP SHA-256 is `7d99cba77454c6584d4d933ac0a0ea87b0c37f1214fcf2c7dc6cc2b5528b627e`.

The local manifest SHA-256 is `da3f0f6df6f0f5a674961aeba0e6e7126b1dddd2251baaab4a20da2828573c2c`.

Verify the receipt independently before using the manifest digest as a release reference. Live security scanning, access and workflow testing, local history retention, downloads, printing and rollback remain outstanding on DEV. This record conveys no formal validation approval.
