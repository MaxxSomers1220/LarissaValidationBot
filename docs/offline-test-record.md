# Offline verification · 0.3.4

Tested on Linux with PHP CLI 8.4.28. No Vanderbilt host, live REDCap database, institutional credentials or external storage were used. The development bundle contains the host fixtures, CLI tests and HTTP mock. See BUILD.md for reproduction.

| Check | Evidence |
|---|---|
| Extracted deployment | PHP tokenizer preflight parsed 19 files, zero holds with a supplied REDCap 17.3.5 signal. A 17.3.4 signal triggered a hold. Omitting the version showed a skip. |
| Host stubs | 228 assertions passed per mode for simulated 17.3.5, 17.3.34, 17.3.35, 18.1.2 and missing release. Repeated assertions are the same suite. |
| Policy | Detected versus configured release, site context, proxy signals, extension requirements, optional API and survey expectations, disclosure and historical expectations passed. |
| Native log doubles | Retained ID lookup, invalid and duplicate records, write pause, cooldown, site mismatch and older exports passed. |
| Upgrade | A separate migration check recorded review and profile logs using the 0.3.3 package in a host double, then read those synthetic logs with 0.3.4. The earlier release target was preserved. |
| Trusted digest | Local-only and server-only references, agreement, conflict, bad metadata, wrong bytes, missing files and symlinks exercised. |
| Mock HTTP | Fresh session baseline retrieval, denied bad nonce, comparison and three export formats passed on loopback. |

The included DEV checklist starts with all statuses Not Verified. Complete it in a separate DEV environment. Actual Windows paths, production proxy configuration, framework authentication, security scan and live log retention remain site-specific.
