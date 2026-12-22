# Evidence management

Dashboard review history and profiles have separate log events. Self-checks consume one of the latest 25 profile slots. Export before rollover or rollback. Save the run ID, profile, library version, timestamp, baseline ID, release digest and related change reference in an approved restricted location. Apply institutional retention and backup rules.

Profile hashes cover JSON snapshots before the sha256 field is added. The release manifest covers payload files and is separate from evidence hashes. Neither proves operator identity or detects deleted runs. REDCap can log operator and network metadata. Do not share raw host logs.

Malformed recent profile evidence blocks the profile view with HTTP 503. Preserve logs and escalate for review. Avoid editing snapshots or bypassing checks. Use approved backup procedures.
