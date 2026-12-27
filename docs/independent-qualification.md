# Independently checking Larissa v0.7.0

The module can check its own files and evidence. A second test outside the installed module checks how it responds to known inputs and failures. This exercise is offline. It does not qualify a live REDCap installation or establish independent human review.

## Repeat the offline challenge

Use a trusted source checkout and a separately verified, extracted DEV package outside the web root. Keep the source revision, ZIP and manifest digests, PHP version, date, console output and any discrepancies with the test record. Use PHP CLI 8 or later.

```sh
php tests/framework.php /staging/larissa_v0.7.0
php tests/independent-qualification.php /staging/larissa_v0.7.0
```

The second command takes about 11 seconds. It submits the dashboard forms through the packaged page handlers with an in-memory host. It waits through the actual cooldown without editing timestamps or stored checksums. It does not call Larissa’s evaluators or comparison functions directly. The challenge inputs and expected findings are fixed in the test script. A failed assertion stops the test with a nonzero exit code.

| Test | Reference behavior | Deliberate change on the second run |
|---|---|---|
| `profile/OQ-EM4` | `sanitizeFieldName` preserves `QA_path_12`, reduces `Qa- step.2!` to `Qastep2` and removes all characters in `!.-`. | The middle case returns an unexpected marker. The report must show a failure and omit the marker. |
| `profile/OQ-EM5` | `convertIntsToStrings` converts 7, 0 and −12 into strings and preserves the keys, `"007"` and null. | The returned value loses the minus sign. The report must show a failure. |

These expectations follow the [Vanderbilt framework method descriptions](https://github.com/vanderbilt-redcap/external-module-framework-docs/blob/main/methods/README.md#framework-methods). The test double uses predefined responses. No project field or database row is accessed by either helper.

The first packet must have no comparison. The second must use the first full profile as its baseline. Both **Generate Validation Packet** and **Generate Change Control Report** must show the two regressions. JSON and CSV must identify both changes from **Pass** to **Fail**. An absent checkbox helper stays **Not Verified** and the unconfigured release target yields **Observed**. The 65 results across three sources confer zero verified requirements in this empty local library. Viewing reports must leave probe and write counts unchanged. The original JSON must replay identically after the second run.

## Review on an isolated DEV host

1. Have a reviewer record the expected outcomes from the framework documentation before running the [DEV checklist](DEV-checklist.csv). Verify the installed build against a separately retained release receipt and record the exact REDCap and PHP versions, environment and alias.
2. Choose **Verify System**. Record the packet ID, the three source run IDs and any selected baseline. Use **Evidence History** to download JSON and CSV. Compare both helper procedures, observed results and statuses with the expected values above. Only the offline double injects faults. Never change the installed framework to simulate a failure.
3. After the cooldown, repeat verification under the same conditions. Identify the baseline in the new change report and compare its values with the corresponding stored profile export. Check any changed readings and any unresolved findings against independent administrative evidence. Verify that routine clock progression has not been classified as a regression.
4. Reopen the first packet and compare its JSON with the retained original. Reconcile the packet and standalone change report with the second export. Inspect both print previews on US Letter. Confirm that opening and printing reports added no verification runs.
5. Preserve the two sets of evidence, reviewer identity, date and any retest references under local procedures. Keep offline outcomes separate. Leave activities that were not performed **Not Verified**. Any acceptance decision belongs to the institution.
