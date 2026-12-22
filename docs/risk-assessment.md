# Operational risk review

| Risk | Control | Residual risk and response |
|---|---|---|
| Wrong package | Detached manifest digest and offline comparison | A compromised source can replace both. Authenticate the receipt separately. |
| Inappropriate access | Framework authentication, CSRF and system-context checks | Test denied routes on each supported host version. |
| Overlapping runs | Cooldowns and dashboard stale-form guards | Concurrent requests can race. Use one operator during testing. |
| Evidence loss | Log readback, profile digests and exports | Retention and deletion are host-controlled. Archive externally. |
| False assurance | Explicit scope and unavailable status | Test service delivery and recovery independently. |
| Host metadata exposure | Restricted views and bounded results | Treat exports and host log metadata as internal. |
