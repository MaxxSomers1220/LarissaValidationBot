# Architecture

The module entry class checks authentication, system context, enablement and super-user status before dispatch. Controller constructs framework URLs and registers the protected forms. REDCap validates the native token. The dashboard uses Checks, History and Review for the nine-check review cycle.

Profiles use Console, Runs, Library, SelfCheck, Store and Report. The self action uses a distinct result set and the same protected POST, cooldown, history and export path. The log adapter confirms the saved digest by reading it back. The development mock substitutes synthetic facts and a local repository. Only the deployment ZIP belongs under modules.

Both paths use Evidence to build document metadata and classify checks. Dashboard reports derive the document ID, fields and mapping keys from the saved snapshot. Only the historical review message and recency depend on the export context. Profiles and self-checks save the new report fields before calculating the snapshot checksum. The older profile reader exports earlier snapshots as recorded. No new storage tables or migration steps are required.

The offline verifier checks the extracted tree without executing Larissa. The [methodology](methodology.md) is bundled with the module. External services, project writes, broader inventory and scheduled testing are outside this release.
