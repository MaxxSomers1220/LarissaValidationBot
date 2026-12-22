# Architecture

The module entry class checks authentication, system context, enablement and super-user status before dispatch. Controller constructs framework URLs and registers the protected forms. REDCap validates the native token. The dashboard uses Checks, History and Review for the nine-check review cycle.

Profiles use Console, Runs, Library, SelfCheck, Store and Report. The self action uses a distinct result set and the same protected POST, cooldown, history and export path. The log adapter confirms the saved digest by reading it back. The development mock substitutes synthetic facts and a local repository. Only the deployment ZIP belongs under modules.

The offline verifier checks the extracted tree without executing Larissa. Future remote services, module inventory, project writes and scheduled testing remain outside this release.
