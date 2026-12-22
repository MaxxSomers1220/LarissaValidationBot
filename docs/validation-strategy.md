# DEV validation strategy · v0.3.6

Use the [methodology](methodology.md) to plan the review. Save a working copy of the [DEV checklist](DEV-checklist.csv) in local controlled storage. All rows start **Not Verified**. This is a plan for a site trial. Offline fixtures cannot establish compatibility with the local host.

## Prepare the environment

Record the intended use, affected workflows, local change reference, versions and test date. Prioritize access control, integrity of the installed code and reliable evidence handling. Agree on expected outcomes before running the checks. Use a DEV instance isolated from production. Export existing evidence before a version switch.

## Exercise the module

| Checklist | Procedure |
|---|---|
| DEV-01 through DEV-03 | Verify the package on each node and review REDCap’s host security scan. Test system-level access, denied project contexts, ordinary user denial, session expiry, authenticated AJAX and the standard form. A rejected request must leave the verification run count unchanged. |
| DEV-04 and DEV-05 | Compare the dashboard and profile release checks with a blank target, a deliberately different target and, where applicable, a matching target. Change only the module’s expected release. Restore the intended setting before taking a baseline. A readable version should display **Observed**, **Warning** and **Pass** respectively. A missing signal stays **Not Verified**. |
| DEV-06 through DEV-08 | Run **Verify module** twice and review integrity and history. Compare the dashboard run with its native log receipt. Allow ten seconds between profile or self-check runs and five seconds between dashboard runs. Use one operator at a time. |
| DEV-09 and DEV-10 | Compare a full Pre-upgrade baseline with Post-upgrade on the unchanged host before testing a controlled change. Investigate missing checks, unexpected changes and errors. Record policy changes separately from regressions. |
| DEV-11 and DEV-12 | Reconcile all three export formats for each scope. Confirm repeat exports preserve document identity. Save the evidence, test a DEV version switch when possible and check the earlier results after returning. Reconfirm the release reference and run a fresh baseline. |

## Resolve gaps locally

Keep actual observations and sanitized evidence references in the checklist. For a discrepancy record the impact, action, retest ID and outstanding risk. Preserve both runs. Leave unperformed work **Not Verified** and record the reason. Check the underlying evidence before treating a deferred service as resolved in the site record.

For example, verify email delivery using an approved DEV mailbox and review background job history through authorized administrative tools. Use the separate synthetic project plan for any relevant workflow tests. Larissa does not perform those procedures or read project records. Keep credentials, identifiers, participant data and raw logs out of the review material.

Retain the checklist, report references, independent supporting documents and any exception decisions together under local policy. Make the release decision separately. The reports provide technical evidence only. Larissa does not sign or approve validation.
