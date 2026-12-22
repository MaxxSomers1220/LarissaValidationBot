# Validation strategy

1. Establish the intended REDCap version, supported PHP release and approved package digest. Verify the extracted folder before enabling it on DEV.
2. Run the host security scan. Confirm ordinary users and project contexts are denied and invalid POSTs create no log entries.
3. Run Verify Larissa twice, waiting at least ten seconds. First use can show no prior history. Confirm the next run checks the previous digest. Export each format and reconcile the run ID.
4. Run the nine dashboard checks and a Pre-upgrade profile. Perform a no-change comparison before testing a controlled upgrade. Investigate unexplained changes, omissions and errors. Validate any required services independently.
5. Use the separate synthetic test plan for functional checks in an isolated project. Record exceptions and the local release decision separately. Exercise rollback and re-read earlier evidence.

The module reports technical observations. No formal approval, signature or compliance status is generated.
