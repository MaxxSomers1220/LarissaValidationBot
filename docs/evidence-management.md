# Evidence management

Dashboard review history and profiles have separate log events. Self-checks consume one of the latest 25 profile slots. Use Find run with the original ID while older evidence is retained. Export before expiry or rollback. Prior schema 1 and 2 dashboard records retain historical targets. Schema 3 records the local label and permits no target. Save the run ID, profile, library version, timestamp, baseline ID, release digest and related change reference in an approved restricted location. Apply institutional retention and backup rules.

Profile hashes cover JSON snapshots before the sha256 field is added. The release manifest covers payload files and is separate from evidence hashes. Neither proves operator identity or detects deleted runs. REDCap can log operator and network metadata. Do not share raw host logs.

Malformed recent entries are excluded from comparisons and pause writes in that view. Valid records remain readable. A repository outage can prevent the profile page from loading. Preserve logs and escalate for review. Avoid editing snapshots or bypassing checks. Use approved backup procedures.
