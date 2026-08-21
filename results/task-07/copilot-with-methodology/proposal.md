# Proposal: ALZF-569 — [BE] Therapeutics — Clinical Trial node D7 to D11 migration

## Summary

Build a `BrfNodeClinicalTrial` source plugin and a corresponding `migrate_plus.migration.*` YAML that migrates D7 `therapeutics_clinical_trial` nodes (12 data fields: participant counts, dates, NCT trial ID, sponsor/condition/stage taxonomy references, trial country, and aborted/has-result flags) into the D11 `clinical_trial` content type defined in ALZF-566. The migration must declare a hard dependency on the therapeutics node migration, since every clinical trial references its parent therapeutic via `field_thera_ref_therapeutic`. Migrated data is the sole data source for both the FE3 timeline visualization and the trial table on therapeutic detail pages — no separate `clinical_trial_timeline` migration is needed (confirmed by ALZF-577: `therapeutics_timeline` is a display-only anchor node with no real field content).

## Linked Open Question Status

ALZF-577 is linked and **has been answered and confirmed from D7 source code** (Option A: no separate migration plugin required). Per the OpenSpec rule to not proceed with design while an open question is unresolved, this is not a blocker — the answer is documented in the ticket with supporting evidence (the D7 render logic for `/therapeutics/timeline/*` reads exclusively from `therapeutics_clinical_trial` fields). Proceeding with design on that basis.

## Alternative Approaches

### Option A — Single source plugin covering both content and metadata (recommended)
One `BrfNodeClinicalTrial` source plugin extends the standard D7 node source plugin, adding `joins`/derived fields as needed for taxonomy term lookups. One migration YAML with `migration_dependencies.required: [therapeutic node migration]` and `migration_dependencies.optional: [company terms, diseases_and_conditions terms, therapeutic_stage_status terms]`.

**Tradeoffs:**
- (+) Matches the existing D7 data model 1:1 — lowest mapping risk.
- (+) Single migration to run, monitor, and roll back.
- (−) All 12 fields must be process-mapped up front; no incremental delivery within the ticket.

### Option B — Split into a "core fields" migration plus a "reference fields" follow-up migration
Migrate scalar fields (dates, counts, trial ID, booleans) in a first migration, then a second migration to attach entity-reference fields (sponsors, condition, stage, therapeutic) once dependent migrations are confirmed stable.

**Tradeoffs:**
- (+) De-risks entity-reference lookup failures by isolating them.
- (−) Two migrations to sequence, roll back, and keep in sync; unnecessary complexity for 12 fields on one bundle.
- (−) Splits a single content type's data across two migration runs, complicating re-run/rollback semantics.

### Option C — Reuse a generic/shared node migration base with field-mapping config only (no dedicated source plugin)
Rely on a generic D7 node source plugin (e.g. `d7_node` from `migrate_drupal`) and do all field/entity-reference mapping in process pipelines only, without a bundle-specific `BrfNodeClinicalTrial` class.

**Tradeoffs:**
- (+) Less custom PHP to maintain.
- (−) The ticket explicitly asks for a `BrfNodeClinicalTrial` source plugin — likely needed because `field_thera_trial_country` (addressfield → country-only) and multi-sponsor entity references need custom `prepareRow()` logic that generic source plugins don't provide out of the box.
- (−) Diverges from the ticket's stated scope.

## Recommended Approach

**Option A.** It matches the ticket's explicit ask (one source plugin, one migration YAML), aligns with the confirmed D7 data model (12 fields on one bundle, no separate timeline data), and keeps rollback/re-run behavior simple (one migration ID to `migrate:rollback` / `migrate:import` as a unit). Custom `prepareRow()` logic in `BrfNodeClinicalTrial` handles the addressfield country extraction and any multi-value sponsor normalization; standard `migration_lookup` process plugins handle the entity-reference fields once dependency migrations exist.

## Open Questions

1. **D11 field names/machine names for `clinical_trial` bundle** — ALZF-566 is referenced as defining the destination structure but was not provided in this ticket. Field-level mapping in `design.md` assumes D7 names carried forward (e.g. `field_thera_trial_id` → `field_thera_trial_id`); this must be confirmed against the actual ALZF-566 content type definition before the migration YAML is finalized.
2. **Migration ID of the therapeutics node migration** — the required `migration_dependencies` entry needs the actual machine name of the therapeutics node migration (not specified in this ticket or its linked items).
3. **Taxonomy migration IDs** — machine names for the `company`, `diseases_and_conditions`, and `therapeutic_stage_status` term migrations are needed for `migration_dependencies.optional` and for `migration_lookup` source migration references.
4. **Cardinality of `field_thera_trial_sponsers`** — ticket lists it as a single entityreference field, but Leqembi is called out as having "multiple sponsors." Need to confirm whether this D7 field is genuinely multi-value (unlimited cardinality) or whether multiple sponsors are represented via multiple trial nodes.
5. **Unpublished/orphaned trial nodes** — no acceptance criteria state whether unpublished D7 clinical trial nodes, or trials whose `field_thera_ref_therapeutic` target was never migrated, should be migrated, skipped, or logged as migration failures.
