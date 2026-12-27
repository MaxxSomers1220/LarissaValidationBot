# DEV validation strategy · v0.7.1

Use the [methodology](methodology.md) to plan the review. Save a working copy of the [DEV checklist](DEV-checklist.csv) in controlled local storage. **All 46 live activities for this build start as Not Verified.** Record observed outcomes and evidence references only after performing each activity. An offline test result cannot establish compatibility with the institution’s host.

## Rehearse offline

From a source checkout, run `php tools/preview.php /path/to/new-preview-directory` with a new local output directory outside the web root. Review the eight individual documents, evidence appendix, complete packet, JSON and CSV. The fictional example uses 15 requirements and nine simulated dashboard checks. Expect eight passes, one **Not Verified**, six local requirements **Not Run** and an incomplete Validation Summary Report.

This fixture exercises report generation without REDCap. The example template in Control Center contains only illustrative requirements. It has no simulated run, does not use host observations and cannot be activated as a local revision. Never transfer simulated outcomes to site evidence.

## Prepare the environment

Record the intended use, affected workflows, local change reference, versions, test date and expected outcomes before testing. Use DEV isolated from production. Export existing evidence and keep the earlier package, release receipt and settings reference for rollback. For first use, select DEV and accept the random alias or choose a distinct non-sensitive code. On an upgrade, confirm the existing labels before running checks. Record the exact environment and alias on the checklist copy. Prepare controlled synthetic procedures and evidence references for any manual testing.

## Exercise the module

| Checklist | Procedure |
|---|---|
| DEV-01 through DEV-03 | Verify the package on each node and review REDCap’s host security scan. Test system-level access, denial in project contexts, ordinary user denial, session expiry, authenticated AJAX and the standard dashboard form. A rejected request must leave verification counts unchanged. |
| DEV-04 and DEV-05 | Compare dashboard and profile release checks with a blank target, a deliberately different target and, where applicable, a matching target. Change only Larissa’s expected release. Restore the intended setting before taking a baseline. A readable version should display **Observed**, **Warning** and **Pass** respectively. A missing signal stays **Not Verified**. |
| DEV-06 through DEV-08 | Run **Verify module** twice and review integrity and history. Compare the dashboard run with its native log receipt. Allow ten seconds between profile or self-check runs and five seconds between dashboard runs. Use one operator at a time. |
| DEV-09 and DEV-10 | Compare a full Pre-upgrade baseline with Post-upgrade on the unchanged host before testing a controlled change. Investigate missing checks, unexpected changes and errors. Record policy changes separately from regressions. |
| DEV-11 | Reconcile JSON, CSV and printable HTML for dashboard, profile and self-verification. Confirm repeat exports preserve document identity. Save the run references. Perform DEV-12 together with DEV-26 after saving a packet. |
| DEV-13 through DEV-15 | Test both new Control Center pages, including missing or invalid form tokens and unauthorized access. Record the existing revision counts. Explore the read-only example, return to the local library and save a plan and a requirement. Verify read-only history and stale edit rejection. |
| DEV-16 through DEV-18 | Compare the same scoped requirement with missing evidence, an observation and a verified technical match where available. An exact IQ criterion requires an expectation identical to the recorded value and **Reviewed** status. Confirm repeated facts do not inflate coverage. Check isolation using another permitted DEV alias and restore the original labels. |
| DEV-19 through DEV-21 | Test manual verification and documentary evidence review using controlled procedures. Verify that gaps, deferrals and local risk decisions carry into the assessment. Check the effect of a criteria edit and preserve the earlier result. Record an exception or retest only when it actually occurs. |
| DEV-22 through DEV-24 | In **Validation Reports**, apply the scope and select retained evidence. Compare the primary run with the recorded baseline and compare two library revisions separately. Trace a requirement through qualification, matrix, risk register and summary. Check individual previews, full packet, structured exports and US Letter printing. Record run counts before and after. |
| DEV-25 | Save the packet for review. Capture its packet ID, document IDs, scope, library revision, run IDs and exported copies. Change a local criterion in a later revision. Reopen the saved packet through **Packet history** and verify the original acceptance criteria and findings. |
| DEV-27 and DEV-28 | Rehearse a change with two controlled local procedures. Compare the original and revised scope. Check both uncredited historical results, reject an incomplete reuse decision and confirm a documented reuse and a separate retest. |
| DEV-29 and DEV-30 | Compare the direct previews with structured exports. Include a controlled local discrepancy and a secondary technical finding where available. Inspect scope filters, missing baselines, action ownership and all references. |
| DEV-31 | With a second authorized reviewer, retrieve earlier packets and controlled originals. Check the original results and IDs against saved copies. Create a separate assessment under the new rules. |
| DEV-35 through DEV-37 | Run the logic and functional profile. Inspect fixed inputs and results, then compare two runs and reconcile the printed evidence with JSON and CSV. |
| DEV-38 through DEV-42 | Exercise the four dashboard actions, the upgrade baseline and site isolation. Follow the [independent review guide](independent-qualification.md) on the deployed DEV build. |
| DEV-43 through DEV-46 | On an isolated test installation exercise setup, label preservation, stale and invalid submissions and the latest packet display. Check the saved full-profile comparison against the original baseline. Confirm that historical nine-check runs remain accessible under **Advanced tools**. |

## Rehearse an inspection

Use the [offline upgrade exercise](inspection-rehearsal.md) to practice the review without access to a host. For DEV-32 through DEV-34, use independently controlled material in an isolated environment. Record the actual result. Preserve the full packet, standalone change report, structured copies and selected revision IDs. Confirm any missing institutional fields with the responsible team.

## Exercise rollback and return

Complete DEV-12 and DEV-26 together under the local DEV change procedure. Export the native reports, packet, library revision reference and any independent records first. Preserve the log history. On each node use the retained prior module version under the same `larissa` prefix and restore its corresponding trusted manifest reference. Recheck the earlier version’s own report exports. Versions predating the validation workspace cannot display the new packet events. v0.4.0 cannot interpret extended requirements revisions. Keep validation editing paused on older versions.

Return all nodes to v0.7.1, verify the package and corresponding digest, restore the original labels and confirm the intended settings. Retrieve the previous run, library and saved packet by ID. Compare them with the controlled pre-switch copies and verify that an eligible v0.7.0 baseline can still be selected. Leave an unavailable rollback test **Not Verified** and document why. Do not edit historical log entries to make a comparison succeed.

## Resolve gaps locally

For each discrepancy, record its impact, corrective action, retest ID and outstanding risk. Preserve both runs. If a procedure was never performed, the packet can show **Not Run** while the checklist activity remains **Not Verified**. Review the underlying evidence before resolving a deferred service in the site record.

For example, verify email delivery using an approved DEV mailbox or review background job history through authorized administrative tools. Use a separate synthetic project plan for any applicable workflow tests. Larissa does not perform those procedures or read project records. Keep credentials, personal identifiers, participant data and raw logs out of the review material.

Retain the checklist, reports, independent supporting documents and exception decisions together under local policy. The institution makes approval and release decisions separately.
