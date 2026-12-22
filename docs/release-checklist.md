# Release checklist

- [ ] Review source, metadata, version increments, compatibility and test catalogue.
- [ ] Build twice from the reviewed source. Compare ZIP digests. Verify extracted files and run preflight, host, negative integrity and mock tests.
- [ ] Preserve the receipt separately. Validate on each DEV node and run REDCap Module Security Scanning. Resolve findings and test rollback.
- [ ] Record reviewer, date, tested versions and outstanding exceptions. Tag the reviewed commit using semantic versioning only with release authorization. Never replace approved version contents.
- [ ] Before Consortium submission confirm applicable terms, trusted institutional hosting, public source approval, license, author contact, support plan and current submission rules. Check topics redcap, redcap-external-module and redcap-repo. None of these distribution decisions is implied by a DEV build.

Background reading includes [Cheng et al., JAMIA 2025](https://doi.org/10.1093/jamia/ocaf073) and [Vanderbilt framework documentation](https://github.com/vanderbilt-redcap/external-module-framework-docs). Check current requirements before publication.
