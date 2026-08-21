# Proposal — ALZF-569: [BE] Therapeutics — Clinical Trial node D7 to D11 migration

## Summary

Build a Drupal migration source plugin (`BrfNodeClinicalTrial`) and accompanying
migration YAML configuration to migrate D7 `therapeutics_clinical_trial` nodes
into D11. This migration must run **after** the therapeutics node migration
(ALZF-566 or equivalent), since each clinical trial references its parent
therapeutic via `field_thera_ref_therapeutic`.

The migrated data is the single source of truth for two D11 features:

1. **Timeline visualization (FE3)** — the `/therapeutics/timeline/{type}` page
   builds a chart per therapeutic from clinical trial dates, stage, sponsor,
   participant counts, and result/aborted flags.
2. **Trial table on therapeutic detail pages** — the tabular listing of trials
   shown on each therapeutic's detail page.

## Background / Context

- D7 content type in scope: `therapeutics_clinical_trial` (12 populated data
  fields, per ALZF-577 investigation).
- A second D7 bundle, `therapeutics_timeline`, was investigated in ALZF-577
  and confirmed to carry **no migratable content** — its two fields (`body`,
  `field_thera_targettherapy_type`) are either always NULL or used purely as a
  display-time URL anchor / grouping key that can be derived from data already
  captured on `therapeutics_clinical_trial` and the therapeutics node itself.
  **No separate migration plugin is required for `therapeutics_timeline`.**
  This decision is a hard input to this ticket's scope and is intentionally
  excluded from the deliverables below.
- Reference D7 pages for validation of migrated output:
  - Kisunla (donanemab) — richest dataset, Phase 2 + 3 trials:
    https://www.alzforum.org/therapeutics/donanemab
  - Leqembi — Phase 1/2/3 trials across multiple sponsors:
    https://www.alzforum.org/therapeutics/leqembi

## Goals

- Migrate all `therapeutics_clinical_trial` nodes from D7 to D11, preserving
  every data field listed in the D7 bundle inventory.
- Correctly resolve all entity reference fields (therapeutic, condition,
  sponsor company, stage/status term) to their **migrated D11 entity IDs**,
  not stale D7 nids/tids.
- Preserve country data using the Address module's expected field shape
  (ISO 3166-1 alpha-2 country code only — D7 had no address lines/locality).
- Ensure migration dependency ordering: clinical trial migration must declare
  a `migration_dependencies` requirement on the therapeutics node migration
  and the relevant taxonomy migrations (company, condition, stage/status).
- Produce output that is functionally sufficient to power both FE3 timeline
  and the trial table with no additional migration work.

## Non-Goals

- Migrating `therapeutics_timeline` nodes/bundle (confirmed not needed, see
  ALZF-577).
- Building the FE3 timeline rendering logic itself (frontend ticket).
- Building the trial table display component (frontend/theming ticket).
- Defining the D11 `clinical_trial` content type/field structure — that is
  owned by ALZF-566 and treated here as a given target schema.
- Historical data cleanup or correction of source data quality issues in D7
  (e.g., missing NCT IDs) beyond straightforward null-safe handling.

## Assumptions

- The D11 `clinical_trial` content type (per ALZF-566) mirrors D7 field names
  where reasonable and uses entity reference fields for taxonomy relationships
  and the Address module for the country field.
- Taxonomy migrations for `company`, `diseases_and_conditions`, and
  `therapeutic_stage_status` already exist or are delivered alongside/before
  this migration, with stable ID maps available via migrate's `migration_map`
  lookups.
- The therapeutics node migration (ALZF-566 or a dedicated
  `BrfNodeTherapeutic` migration) exists and exposes a migration map keyed by
  D7 node id.

## Risks / Open Questions

- `field_thera_trial_sponsers` is a multi-value entity reference (a trial can
  have several sponsors) — confirm cardinality in target D11 field.
- Some D7 trials may have no `field_thera_ref_therapeutic` value or reference
  a therapeutic that itself fails to migrate; need a defined skip/log
  behavior rather than a hard migration failure.
- `field_thera_trial_aborted` / `field_thera_trial_has_result` are D7 booleans
  stored as 0/1 — confirm D11 target fields are boolean, not integer.
