# Compatibility matrix

| Component | Declared or simulated | Live evidence |
|---|---|---|
| REDCap | Minimum 17.3.5, blank target by default | Pending |
| Framework | 17, system level only | Pending |
| PHP | Module minimum 8.0, use host-supported PHP | Pending |
| Host double | 17.3.5, 17.3.34, 17.3.35, 18.1.2 and missing version signals | Synthetic only |
| Platform | Offline PHP 8.4.28 on Linux. Native path separators and symlink rejection in use. | Windows, load balancers and multi-node hosts pending |
| Prior evidence | Native dashboard logs and legacy reader, recent compatible profile runs | Test retention and rollback locally |

Record the actual DEV build, PHP version, framework, test date, run IDs and unresolved differences before claiming compatibility. The module minimum alone does not establish host support.
