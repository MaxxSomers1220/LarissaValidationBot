# Test catalogue · 0.3.4

IDs are scoped to each table. Dashboard and profile observations overlap. Expected REDCap release is configurable.

## Review dashboard

| ID | Check | Method | Expectation | Limitation |
|---|---|---|---|---|
| review/ENV-01 | REDCap release | Read the REDCAP_VERSION constant. | Readable release or configured target | A version match does not establish patch status or approval. |
| review/ENV-02 | PHP runtime | Compare PHP_VERSION_ID with the module minimum. | PHP 8.0 or later | This is only the Larissa minimum. Check the REDCap and vendor support policies separately. |
| review/ENV-03 | Time zone | Resolve the active PHP time zone and read the current UTC offset. | A resolvable time zone and offset | Confirm the zone against local policy. This does not test clock synchronization. |
| review/EM-01 | Module identity | Read the directory name through the External Module Framework. | larissa_v0.3.4 | Identifies the running folder only. It does not verify file integrity. |
| review/DB-01 | Database connectivity | Run SELECT 1 AS probe through the framework. | One row with the value 1 | No database tables are read. Replication, writes and failover are outside this check. |
| review/WEB-01 | HTTPS signal | Inspect only the HTTPS server flag. | HTTPS reported by PHP | A load balancer may terminate TLS upstream. Confirm browser TLS and the trusted proxy configuration separately. |
| review/WEB-02 | Secure cookie setting | Read session.cookie_secure for this request. | Enabled | REDCap or an upstream service may override the cookie. Inspect the delivered cookie separately. |
| review/WEB-03 | HttpOnly cookie setting | Read session.cookie_httponly for this request. | Enabled | This check does not inspect cookie contents or prove the effective browser attributes. |
| review/WEB-04 | Error display | Read display_errors for this request. | Disabled | Development configurations can differ. This does not test custom error handlers or log access. |

## Verification profiles

| ID | Check | Method | Expectation | Limitation |
|---|---|---|---|---|
| profile/ENV-01 | REDCap version | REDCAP_VERSION | Readable release (detection only, no site target) | Does not assess support lifecycle |
| profile/ENV-02 | PHP version | PHP_VERSION | Numeric release | Compatibility untested |
| profile/ENV-03 | Database connectivity | Module query SELECT 1 AS probe | Returns 1 | No tables or writes tested |
| profile/ENV-04 | Server clock | PHP default timezone and clock | Valid timezone and timestamp | No comparison with trusted time |
| profile/ENV-05 | HTTPS | Server HTTPS indicator | HTTPS enabled | Proxy termination may hide TLS. Certificates and redirects untested |
| profile/CFG-01 | API configuration | api_enabled flag | No site requirement | No authenticated request |
| profile/CFG-02 | Survey configuration | surveys_enabled flag | No site requirement | No project or survey inspected |
| profile/CFG-03 | External module framework | Module inheritance | Framework class active | No other modules examined |
| profile/SEC-01 | Authentication method | Allowlisted auth_meth_global label | Recognized method | Login and enforcement untested |
| profile/SEC-02 | Secure session cookie | PHP session.cookie_secure | Enabled | Effective browser cookies untested |
| profile/SEC-03 | HttpOnly session cookie | PHP session.cookie_httponly | Enabled | Effective browser cookies untested |
| profile/EXT-1 | PHP · mysqli | extension_loaded | No site requirement | Availability in this PHP process only |
| profile/EXT-2 | PHP · openssl | extension_loaded | No site requirement | Availability in this PHP process only |
| profile/EXT-3 | PHP · curl | extension_loaded | No site requirement | Availability in this PHP process only |
| profile/EXT-4 | PHP · mbstring | extension_loaded | No site requirement | Availability in this PHP process only |
| profile/EXT-5 | PHP · json | extension_loaded | No site requirement | Availability in this PHP process only |
| profile/EXT-6 | PHP · xml | extension_loaded | No site requirement | Availability in this PHP process only |
| profile/EXT-7 | PHP · zip | extension_loaded | No site requirement | Availability in this PHP process only |
| profile/EXT-8 | PHP · fileinfo | extension_loaded | No site requirement | Availability in this PHP process only |
| profile/EXT-9 | PHP · gd | extension_loaded | No site requirement | Availability in this PHP process only |
| profile/EXT-10 | PHP · sodium | extension_loaded | No site requirement | Availability in this PHP process only |
| profile/EXT-11 | PHP · intl | extension_loaded | No site requirement | Availability in this PHP process only |
| profile/INI-session.use_strict_mode | session.use_strict_mode | ini_get | Enabled | Review against local policy |
| profile/INI-session.use_only_cookies | session.use_only_cookies | ini_get | Enabled | Review against local policy |
| profile/INI-display_errors | display_errors | ini_get | Disabled | Review against local policy |
| profile/INI-expose_php | expose_php | ini_get | Disabled | Review against local policy |
| profile/INI-allow_url_include | allow_url_include | ini_get | Disabled | Review against local policy |
| profile/INI-log_errors | log_errors | ini_get | Enabled | Review against local policy |
| profile/SVC-1 | API availability | Deferred | Service available | Requires an endpoint probe |
| profile/SVC-2 | File repository | Deferred | Service available | No project files accessed |
| profile/SVC-3 | Background jobs | Deferred | Service available | No reliable scheduler signal mapped |
| profile/SVC-4 | Email configuration | Deferred | Service available | No safe provider indicator mapped |

## Self-verification

| ID | Check | Method | Expectation | Limitation |
|---|---|---|---|---|
| self/LAR-001 | Installed version | Compare entry class, library and folder | Matching release | One web node only |
| self/LAR-002 | Host compatibility | Compare minimum versions and framework methods | REDCap 17.3.5+, PHP 8+, required interface | Confirm framework 17 in Control Center |
| self/LAR-003 | Required files | Check fixed package inventory | All payload files readable | Extra files are checked offline |
| self/LAR-004 | Release integrity | Compare SHA-256 with pinned manifest | All listed files match | Trust depends on an independently supplied digest and authorized settings access |
| self/LAR-005 | Configuration | Read module metadata | Expected namespace, framework, dashboard and protected routes | Static checks only |
| self/LAR-006 | Check library integrity | Verify definition, observation and comparison sources | All library sources match pinned manifest | Does not prove check correctness |
| self/LAR-007 | Evidence access | Read current profile repository | Successful history query | If storage fails the page returns 503 before execution |
| self/LAR-008 | Historical checksums | Recompute profile digests | All loaded digests agree | Recent window only. No deletion detection |
| self/LAR-009 | Administrator context | Recheck framework access guard | Authenticated system administrator | Test negative paths separately |
| self/LAR-010 | Report rendering | Render synthetic evidence in memory | Marker in JSON, CSV and HTML | Download and print require manual checks |
