# Security and reporting

Use the institution’s private REDCap support or incident channel. The author email in config.json is a placeholder. Avoid posting host URLs, logs, account names, cookies, tokens or research data to public issues. Supply sanitized reproduction steps, module version, affected check IDs and observed impact.

On an unexpected integrity failure stop running the module. Preserve the evidence, disable the affected version through Control Center and compare a clean copy offline against a separately trusted receipt. Escalate unexplained differences before restoring service. A successful self-check cannot establish that the executing verifier is trustworthy.

For validation records use only short, sanitized procedural descriptions and opaque local reference codes. Host log access, exports, backups and retention must be controlled. The application rejects uploads and some recognizable sensitive input. It cannot identify every private detail in free text. Do not supply personal or study identifiers, credentials, links, document contents or raw logs. A site alias scopes evidence by exact label and must be changed before using an installation cloned from another environment. See [storage and migration](docs/validation-model.md).
