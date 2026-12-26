# Offline inspection rehearsal

**Fictional DEV / DemoLab · REDCap 17.3.33 to 17.3.34 · DEMO-042**

The same synthetic maintenance release, controlled procedures and corrections were assessed with the v0.4.1 and v0.5.0 report generators. No host, research records, official validation decision or regulatory inspection was involved. The simulated source runs intentionally retain their original module version of 0.4.1 in both exports. The report generation version is a separate field.

## Can a reviewer reconstruct the change?

| Question | Observation in v0.4.1 | What to look for in v0.5.0 |
|---|---|---|
| Why is the API requirement verified? | The report shows a corrected result and RT-107. The original DEV-107 identifier is absent even with the earlier revision selected. | In **Earlier findings and follow-up**, trace a missing permitted field from EV-API-01 to corrective action FIX-107 and the successful repeat RT-107 with EV-API-02. Verify the disposition externally. |
| Did the institution change the test or the evidence? | The new export evidence ID is grouped with institutional criteria changes. | The consent acceptance change appears separately from plan changes and the new API evidence reference. |
| What needs action now? | Owners, findings and remaining work are spread across sections. | **Review priorities** groups three high-risk unresolved requirements, one missing owner for OQ-AUDIT, the unverified HTTPS signal and a missing closure reference. These categories overlap. |
| Does a passing IQ subset cover the study? | The scope label identifies IQ, with no list of the other requirements. | Apply IQ alone. Both installation criteria have evidence. Four other IDs are outside selection, including PQ-ECONSENT. No result is attributed to the omitted workflows. |

## Expected results

| Requirement | Current result | Supporting record or gap |
|---|---|---|
| IQ-DB | Pass | A fixed database connectivity check. Recovery requires separate evidence. |
| IQ-RECOVERY | Pass | Controlled documentary reuse, REUSE-02. Check the original review and its rationale. |
| OQ-API | Pass | A fresh export comparison passed after a correction. The institution owns closure of DEV-107. |
| OQ-SSO | Not Verified | A sign-out pass predates the change. Repeat the test or document eligible reuse. |
| OQ-AUDIT | Fail | The synthetic correction is missing from the audit history. Assign an owner for DEV-123 and investigate. |
| PQ-ECONSENT | Not Run | Execute the revised consent version and retained-copy procedure. |

Both versions show three verified and three unresolved. Evidence remains incomplete. The technical observation review/WEB-01 is unmapped and requires independent confirmation at the browser and proxy. No additional requirement was added for it.

## Reproduce

From a trusted development checkout outside the web root, use a fresh output directory.

```sh
php tools/rehearsal.php /tmp/larissa-rehearsal
php tests/inspection.php
```

Open `packet.html`, `CHG.html` and `VSR.html`. Each has a matching CSV and JSON. All nine outputs are deterministic for this fixture on the same code. Compare the previous requirements revision against the current one separately from the technical baseline. The fixture fixes synthetic timestamps and IDs in memory and applies sample labels. It never imports local requirements or writes to REDCap. Browser pagination and native log retention require separate DEV checks.

To reproduce the old output, copy only `tests/upgrade-rehearsal.php` and `tools/rehearsal.php` to the same paths in a separate clean checkout of commit `ca3f4dc`, then run the exporter there. Use a different output folder. Compare the IDs recorded inside each packet rather than expecting the document IDs to match across versions.

The rehearsal can test how Larissa presents supplied facts. It cannot show whether a real user can sign in, whether the actual change was authorized, whether an external reference is authentic or whether the institution has met its obligations. Review intermediate revisions and retained originals independently.
