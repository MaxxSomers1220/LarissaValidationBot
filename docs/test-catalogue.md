# Test catalogue · 0.3.5

IDs are scoped to each table. Some observations overlap. Each mapping key identifies one local check for future requirements mapping. It does not establish coverage or approval.

Both REDCap release checks display **Observed** for successful detection without a target. With a configured target, a match displays **Pass** and a mismatch displays **Warning**. An unavailable release remains **Not Verified**.

Optional PHP extensions and API or survey flags are observations until the site sets an expectation. Deferred services identify follow-up methods only and remain **Not Verified**. See the [methodology](methodology.md).

## Review dashboard

| ID | Check | Evidence method | Procedure | Expectation | Limitation | Mapping key |
|---|---|---|---|---|---|---|
| review/ENV-01 | REDCap release | Automated observation or Automated verification | Read the REDCAP_VERSION constant. | Detect release or compare with configured target | A version match does not establish patch status or approval. | LAR-REVIEW-ENV-01 |
| review/ENV-02 | PHP runtime | Automated verification | Compare PHP_VERSION_ID with the module minimum. | PHP 8.0 or later | This is only the Larissa minimum. Check the REDCap and vendor support policies separately. | LAR-REVIEW-ENV-02 |
| review/ENV-03 | Time zone | Automated verification | Resolve the active PHP time zone and read the current UTC offset. | A resolvable time zone and offset | Confirm the zone against local policy. This does not test clock synchronization. | LAR-REVIEW-ENV-03 |
| review/EM-01 | Module identity | Automated verification | Read the directory name through the External Module Framework. | larissa_v0.3.5 | Identifies the running folder only. It does not verify file integrity. | LAR-REVIEW-EM-01 |
| review/DB-01 | Database connectivity | Automated verification | Run SELECT 1 AS probe through the framework. | One row with the value 1 | No database tables are read. Replication, writes and failover are outside this check. | LAR-REVIEW-DB-01 |
| review/WEB-01 | HTTPS signal | Automated verification | Inspect only the HTTPS server flag. | HTTPS reported by PHP | A load balancer may terminate TLS upstream. Confirm browser TLS and the trusted proxy configuration separately. | LAR-REVIEW-WEB-01 |
| review/WEB-02 | Secure cookie setting | Automated verification | Read session.cookie_secure for this request. | Enabled | REDCap or an upstream service may override the cookie. Inspect the delivered cookie separately. | LAR-REVIEW-WEB-02 |
| review/WEB-03 | HttpOnly cookie setting | Automated verification | Read session.cookie_httponly for this request. | Enabled | This check does not inspect cookie contents or prove the effective browser attributes. | LAR-REVIEW-WEB-03 |
| review/WEB-04 | Error display | Automated verification | Read display_errors for this request. | Disabled | Development configurations can differ. This does not test custom error handlers or log access. | LAR-REVIEW-WEB-04 |

## Verification profiles

| ID | Check | Evidence method | Procedure | Expectation | Limitation | Mapping key |
|---|---|---|---|---|---|---|
| profile/ENV-01 | REDCap version | Automated observation or Automated verification | REDCAP_VERSION | Detect release or compare with configured target | Does not assess support lifecycle | LAR-PROFILE-ENV-01 |
| profile/ENV-02 | PHP version | Automated observation | PHP_VERSION | Numeric release | Compatibility untested | LAR-PROFILE-ENV-02 |
| profile/ENV-03 | Database connectivity | Automated verification | Module query SELECT 1 AS probe | Returns 1 | No tables or writes tested | LAR-PROFILE-ENV-03 |
| profile/ENV-04 | Server clock | Automated verification | PHP default timezone and clock | Valid timezone and timestamp | No comparison with trusted time | LAR-PROFILE-ENV-04 |
| profile/ENV-05 | HTTPS | Automated verification | Server HTTPS indicator | HTTPS enabled | Proxy termination may hide TLS. Certificates and redirects untested | LAR-PROFILE-ENV-05 |
| profile/CFG-01 | API configuration | Automated observation or Automated verification | api_enabled flag | Observe or compare with configured Enabled or Disabled | No authenticated request | LAR-PROFILE-CFG-01 |
| profile/CFG-02 | Survey configuration | Automated observation or Automated verification | surveys_enabled flag | Observe or compare with configured Enabled or Disabled | No project or survey inspected | LAR-PROFILE-CFG-02 |
| profile/CFG-03 | External module framework | Automated verification | Module inheritance | Framework class active | No other modules examined | LAR-PROFILE-CFG-03 |
| profile/SEC-01 | Authentication method | Automated observation | Allowlisted auth_meth_global label | Recognized method | Login and enforcement untested | LAR-PROFILE-SEC-01 |
| profile/SEC-02 | Secure session cookie | Automated verification | PHP session.cookie_secure | Enabled | Effective browser cookies untested | LAR-PROFILE-SEC-02 |
| profile/SEC-03 | HttpOnly session cookie | Automated verification | PHP session.cookie_httponly | Enabled | Effective browser cookies untested | LAR-PROFILE-SEC-03 |
| profile/EXT-1 | PHP · mysqli | Automated observation or Automated verification | extension_loaded | Observe or require loaded | Availability in this PHP process only | LAR-PROFILE-EXT-1 |
| profile/EXT-2 | PHP · openssl | Automated observation or Automated verification | extension_loaded | Observe or require loaded | Availability in this PHP process only | LAR-PROFILE-EXT-2 |
| profile/EXT-3 | PHP · curl | Automated observation or Automated verification | extension_loaded | Observe or require loaded | Availability in this PHP process only | LAR-PROFILE-EXT-3 |
| profile/EXT-4 | PHP · mbstring | Automated observation or Automated verification | extension_loaded | Observe or require loaded | Availability in this PHP process only | LAR-PROFILE-EXT-4 |
| profile/EXT-5 | PHP · json | Automated observation or Automated verification | extension_loaded | Observe or require loaded | Availability in this PHP process only | LAR-PROFILE-EXT-5 |
| profile/EXT-6 | PHP · xml | Automated observation or Automated verification | extension_loaded | Observe or require loaded | Availability in this PHP process only | LAR-PROFILE-EXT-6 |
| profile/EXT-7 | PHP · zip | Automated observation or Automated verification | extension_loaded | Observe or require loaded | Availability in this PHP process only | LAR-PROFILE-EXT-7 |
| profile/EXT-8 | PHP · fileinfo | Automated observation or Automated verification | extension_loaded | Observe or require loaded | Availability in this PHP process only | LAR-PROFILE-EXT-8 |
| profile/EXT-9 | PHP · gd | Automated observation or Automated verification | extension_loaded | Observe or require loaded | Availability in this PHP process only | LAR-PROFILE-EXT-9 |
| profile/EXT-10 | PHP · sodium | Automated observation or Automated verification | extension_loaded | Observe or require loaded | Availability in this PHP process only | LAR-PROFILE-EXT-10 |
| profile/EXT-11 | PHP · intl | Automated observation or Automated verification | extension_loaded | Observe or require loaded | Availability in this PHP process only | LAR-PROFILE-EXT-11 |
| profile/INI-session.use_strict_mode | session.use_strict_mode | Automated verification | ini_get | Enabled | Review against local policy | LAR-PROFILE-INI-SESSION.USE_STRICT_MODE |
| profile/INI-session.use_only_cookies | session.use_only_cookies | Automated verification | ini_get | Enabled | Review against local policy | LAR-PROFILE-INI-SESSION.USE_ONLY_COOKIES |
| profile/INI-display_errors | display_errors | Automated verification | ini_get | Disabled | Review against local policy | LAR-PROFILE-INI-DISPLAY_ERRORS |
| profile/INI-expose_php | expose_php | Automated verification | ini_get | Disabled | Review against local policy | LAR-PROFILE-INI-EXPOSE_PHP |
| profile/INI-allow_url_include | allow_url_include | Automated verification | ini_get | Disabled | Review against local policy | LAR-PROFILE-INI-ALLOW_URL_INCLUDE |
| profile/INI-log_errors | log_errors | Automated verification | ini_get | Enabled | Review against local policy | LAR-PROFILE-INI-LOG_ERRORS |
| profile/SVC-1 | API availability | Manual verification | Deferred | Service available | Requires an endpoint probe | LAR-PROFILE-SVC-1 |
| profile/SVC-2 | File repository | Manual verification | Deferred | Service available | No project files accessed | LAR-PROFILE-SVC-2 |
| profile/SVC-3 | Background jobs | Documentary evidence | Deferred | Service available | No reliable scheduler signal mapped | LAR-PROFILE-SVC-3 |
| profile/SVC-4 | Email configuration | Manual verification | Deferred | Service available | No safe provider indicator mapped | LAR-PROFILE-SVC-4 |

## Self-verification

| ID | Check | Evidence method | Procedure | Expectation | Limitation | Mapping key |
|---|---|---|---|---|---|---|
| self/LAR-001 | Installed version | Automated verification | Compare entry class, library and folder | Matching release | One web node only | LAR-SELF-LAR-001 |
| self/LAR-002 | Host compatibility | Automated verification | Compare minimum versions and framework methods | REDCap 17.3.5+, PHP 8+, required interface | Confirm framework 17 in Control Center | LAR-SELF-LAR-002 |
| self/LAR-003 | Required files | Automated verification | Check fixed package inventory | All payload files readable | Extra files are checked offline | LAR-SELF-LAR-003 |
| self/LAR-004 | Release integrity | Automated verification | Compare SHA-256 with pinned manifest | All listed files match | Trust depends on an independently supplied digest and authorized settings access | LAR-SELF-LAR-004 |
| self/LAR-005 | Configuration | Automated verification | Read module metadata | Expected namespace, framework, dashboard and protected routes | Static checks only | LAR-SELF-LAR-005 |
| self/LAR-006 | Check library integrity | Automated verification | Verify definition, observation and comparison sources | All library sources match pinned manifest | Does not prove check correctness | LAR-SELF-LAR-006 |
| self/LAR-007 | Evidence access | Automated verification | Read current profile repository | Successful history query | If storage fails the page returns 503 before execution | LAR-SELF-LAR-007 |
| self/LAR-008 | Historical checksums | Automated verification | Recompute profile digests | All loaded digests agree | Recent window only. No deletion detection | LAR-SELF-LAR-008 |
| self/LAR-009 | Administrator context | Automated verification | Recheck framework access guard | Authenticated system administrator | Test negative paths separately | LAR-SELF-LAR-009 |
| self/LAR-010 | Report rendering | Automated verification | Render synthetic evidence in memory | Marker in JSON, CSV and HTML | Download and print require manual checks | LAR-SELF-LAR-010 |
