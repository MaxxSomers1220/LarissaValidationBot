# Test catalogue · 0.3.3

IDs are scoped to each table. Dashboard and profile observations overlap. Expected REDCap release is configurable.

## Review dashboard

| ID | Check | Method | Expectation | Limitation |
|---|---|---|---|---|
| ENV-01 | REDCap release | Read the REDCAP_VERSION constant. | 17.3.34 | A version match does not establish patch status or approval. |
| ENV-02 | PHP runtime | Compare PHP_VERSION_ID with the module minimum. | PHP 8.0 or later | This is only the Larissa minimum. Check the REDCap and vendor support policies separately. |
| ENV-03 | Time zone | Resolve the active PHP time zone and read the current UTC offset. | A resolvable time zone and offset | Confirm the zone against local policy. This does not test clock synchronization. |
| EM-01 | Module identity | Read the directory name through the External Module Framework. | larissa_v0.3.3 | Identifies the running folder only. It does not verify file integrity. |
| DB-01 | Database connectivity | Run SELECT 1 AS probe through the framework. | One row with the value 1 | No database tables are read. Replication, writes and failover are outside this check. |
| WEB-01 | HTTPS signal | Inspect only the HTTPS server flag. | HTTPS reported by PHP | A load balancer may terminate TLS upstream. Confirm browser TLS and the trusted proxy configuration separately. |
| WEB-02 | Secure cookie setting | Read session.cookie_secure for this request. | Enabled | REDCap or an upstream service may override the cookie. Inspect the delivered cookie separately. |
| WEB-03 | HttpOnly cookie setting | Read session.cookie_httponly for this request. | Enabled | This check does not inspect cookie contents or prove the effective browser attributes. |
| WEB-04 | Error display | Read display_errors for this request. | Disabled | Development configurations can differ. This does not test custom error handlers or log access. |

## Verification profiles

| ID | Check | Method | Expectation | Limitation |
|---|---|---|---|---|
| ENV-01 | REDCap version | REDCAP_VERSION | Numeric release | Does not assess support lifecycle |
| ENV-02 | PHP version | PHP_VERSION | Numeric release | Compatibility untested |
| ENV-03 | Database connectivity | Module query SELECT 1 | Returns 1 | No tables or writes tested |
| ENV-04 | Server clock | PHP default timezone and clock | Valid timezone and timestamp | No comparison with trusted time |
| ENV-05 | HTTPS | Server HTTPS indicator | HTTPS enabled | Proxy termination may hide TLS. Certificates and redirects untested |
| CFG-01 | API configuration | api_enabled flag | Enabled | No authenticated request |
| CFG-02 | Survey configuration | surveys_enabled flag | Enabled | No project or survey inspected |
| CFG-03 | External module framework | Module inheritance | Framework class active | No other modules examined |
| SEC-01 | Authentication method | Allowlisted auth_meth_global label | Recognized method | Login and enforcement untested |
| SEC-02 | Secure session cookie | PHP session.cookie_secure | Enabled | Effective browser cookies untested |
| SEC-03 | HttpOnly session cookie | PHP session.cookie_httponly | Enabled | Effective browser cookies untested |
| EXT-1 | PHP · mysqli | extension_loaded | Loaded | Optional components depend on deployment |
| EXT-2 | PHP · openssl | extension_loaded | Loaded | Optional components depend on deployment |
| EXT-3 | PHP · curl | extension_loaded | Loaded | Optional components depend on deployment |
| EXT-4 | PHP · mbstring | extension_loaded | Loaded | Optional components depend on deployment |
| EXT-5 | PHP · json | extension_loaded | Loaded | Optional components depend on deployment |
| EXT-6 | PHP · xml | extension_loaded | Loaded | Optional components depend on deployment |
| EXT-7 | PHP · zip | extension_loaded | Loaded | Optional components depend on deployment |
| EXT-8 | PHP · fileinfo | extension_loaded | Loaded | Optional components depend on deployment |
| EXT-9 | PHP · gd | extension_loaded | Loaded | Optional components depend on deployment |
| EXT-10 | PHP · sodium | extension_loaded | Loaded | Optional components depend on deployment |
| EXT-11 | PHP · intl | extension_loaded | Loaded | Optional components depend on deployment |
| INI-session.use_strict_mode | session.use_strict_mode | ini_get | On | Review against local policy |
| INI-session.use_only_cookies | session.use_only_cookies | ini_get | On | Review against local policy |
| INI-display_errors | display_errors | ini_get | Off | Review against local policy |
| INI-expose_php | expose_php | ini_get | Off | Review against local policy |
| INI-allow_url_include | allow_url_include | ini_get | Off | Review against local policy |
| INI-log_errors | log_errors | ini_get | On | Review against local policy |
| SVC-1 | API availability | Deferred | Service available | Requires an endpoint probe |
| SVC-2 | File repository | Deferred | Service available | No project files accessed |
| SVC-3 | Background jobs | Deferred | Service available | No reliable scheduler signal mapped |
| SVC-4 | Email configuration | Deferred | Service available | No safe provider indicator mapped |

## Self-verification

| ID | Check | Method | Expectation | Limitation |
|---|---|---|---|---|
| LAR-001 | Installed version | Compare entry class, library and folder | Matching release | One web node only |
| LAR-002 | Host compatibility | Compare minimum versions and framework methods | REDCap 17.3.5+, PHP 8+, required interface | Confirm framework 17 in Control Center |
| LAR-003 | Required files | Check fixed package inventory | All payload files readable | Extra files are checked offline |
| LAR-004 | Release integrity | Compare SHA-256 with pinned manifest | All listed files match | Trust depends on independently managed pin |
| LAR-005 | Configuration | Read module metadata | Expected namespace, framework, dashboard and protected routes | Static checks only |
| LAR-006 | Check library integrity | Verify definition and comparison sources | Pinned sources and 32 profile definitions | Does not prove check correctness |
| LAR-007 | Evidence access | Read current profile repository | Successful history query | If storage fails the page returns 503 before execution |
| LAR-008 | Historical checksums | Recompute profile digests | All loaded digests agree | Recent window only. No deletion detection |
| LAR-009 | Administrator context | Recheck framework access guard | Authenticated system administrator | Test negative paths separately |
| LAR-010 | Report rendering | Render synthetic evidence in memory | Marker in JSON, CSV and HTML | Download and print require manual checks |
