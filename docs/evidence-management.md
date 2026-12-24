# Evidence management

Each new report has a stable document ID, revision 1 and a status of **For review**. The prefix identifies the dashboard, profile or self-check. The rest of the ID is the original run ID. Use the 24-character run ID alone in Find run. Re-exporting the same run preserves the document ID. A retest creates a new one. Keep both IDs when documenting a discrepancy.

Use the display_status field for summaries and read it with the assessment and verification_method fields. The raw status alone can describe a successful detection when there is no local criterion. The [methodology](methodology.md) explains the mapping and the manual or documentary follow-up for deferred services.

Dashboard review history and profiles have separate log events. Self-checks consume one of the latest 25 profile slots. Use Find run with the original ID while older evidence is retained. Export before expiry or rollback. Prior schema 1 and 2 dashboard records retain historical targets. Schema 3 records the local label and permits no target. Save the run ID, profile, library version, timestamp, baseline ID, release digest and related change reference in an approved restricted location. Apply institutional retention and backup rules.

Profile hashes cover JSON snapshots before the sha256 field is added. The release manifest covers payload files and is separate from evidence hashes. Neither proves operator identity or detects deleted runs. REDCap can log operator and network metadata. Do not share raw host logs.

Malformed recent entries are excluded from comparisons and pause writes in that view. Valid records remain readable. A repository outage can prevent the profile page from loading. Preserve logs and escalate for review. Avoid editing snapshots or bypassing checks. Use approved backup procedures.

## Validation records

The original verification documents above retain their own IDs and revision 1. A separate, site-specific revision sequence applies to local requirements and another to saved validation packets. Retain the packet ID, full structured export, printed presentation, applicable source reports and locally controlled manual evidence. The [validation model](validation-model.md) specifies event names, fields, bounds, use of native logging and behavior when history expires or fails verification.

Only a deliberate save writes a revision. The source logs remain unchanged. A packet captures the requirements and normalized evidence used in that assessment. Opening it later uses the frozen results. Reviewing an older library against different evidence creates a new assessment. Preserve prior exports and both packet references when a discrepancy is resolved.
