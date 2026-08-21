# Design: ALZF-569 — Clinical Trial node D7 to D11 migration

## Data Model

### Source: D7 `therapeutics_clinical_trial` node bundle (12 fields in scope)

| D7 field | D7 field type | Notes |
|---|---|---|
| `field_number_of_participants` | integer | Planned participant count |
| `field_thera_num_partic_actual` | integer | Actual participant count |
| `field_ther_completion_date` | datestamp | Unix timestamp |
| `field_thera_trial_dates` | datestamp | Trial start date, unix timestamp |
| `field_thera_trial_id` | text | NCT ID (e.g. `NCT01900665`) |
| `field_thera_trial_sponsers` | entityreference → `company` taxonomy | Cardinality TBD (see Gap 4) |
| `field_thera_ref_therapeutic` | entityreference → `therapeutics` node | **Migration dependency driver** |
| `field_thera_ref_condition` | entityreference → `diseases_and_conditions` taxonomy | |
| `field_thera_trial_country` | addressfield | Country subfield only, ISO 3166-1 alpha-2 |
| `field_therapeutic_stage` | entityreference → `therapeutic_stage_status` taxonomy | |
| `field_thera_trial_aborted` | boolean | |
| `field_thera_trial_has_result` | boolean | |

### Destination: D11 `clinical_trial` content type (per ALZF-566, structure assumed — see Gaps)

Assumed D11 field mapping (field names carried forward from D7 where the ticket implies parity; entity reference fields target migrated D11 entities; country uses Address module):

| D7 source | D11 destination (assumed) | Process plugin |
|---|---|---|
| `nid` | (migration map, not a field) | — |
| `field_number_of_participants` | `field_number_of_participants` (integer) | direct copy |
| `field_thera_num_partic_actual` | `field_thera_num_partic_actual` (integer) | direct copy |
| `field_ther_completion_date` | `field_ther_completion_date` (datetime) | `format_date` (unix timestamp → `Y-m-d` or `Y-m-d\TH:i:s`, per D11 field's datetime type) |
| `field_thera_trial_dates` | `field_thera_trial_dates` (datetime) | `format_date` |
| `field_thera_trial_id` | `field_thera_trial_id` (string) | direct copy (trim/validate NCT format optional) |
| `field_thera_trial_sponsers` | `field_thera_trial_sponsers` (entity reference → taxonomy_term) | `migration_lookup` against company term migration, `skip_on_empty` |
| `field_thera_ref_therapeutic` | `field_thera_ref_therapeutic` (entity reference → node) | `migration_lookup` against therapeutics node migration, `skip_on_empty: false` (required — trial without a parent therapeutic is invalid data) |
| `field_thera_ref_condition` | `field_thera_ref_condition` (entity reference → taxonomy_term) | `migration_lookup` against diseases_and_conditions term migration, `skip_on_empty` |
| `field_thera_trial_country` | `field_thera_trial_country` (address, country only) | custom `get`/`callback` in `prepareRow()` to extract `country_iso2` from the addressfield array; map to Address module's `country_code` subfield |
| `field_therapeutic_stage` | `field_therapeutic_stage` (entity reference → taxonomy_term) | `migration_lookup` against therapeutic_stage_status term migration, `skip_on_empty` |
| `field_thera_trial_aborted` | `field_thera_trial_aborted` (boolean) | direct copy |
| `field_thera_trial_has_result` | `field_thera_trial_has_result` (boolean) | direct copy |

## Source Plugin: `BrfNodeClinicalTrial`

- Namespace/location: `modules/custom/brf_migrate/src/Plugin/migrate/source/BrfNodeClinicalTrial.php`.
- Extends the project's existing D7 node source base class (consistent with other `BrfNode*` plugins already in the codebase for other therapeutics bundles — reuse that base rather than extending core `migrate_drupal` `d7_node` directly, to stay consistent with project conventions).
- Plugin ID: `brf_node_clinical_trial` (annotation `@MigrateSource`).
- `prepareRow()` responsibilities beyond the base class:
  1. Extract `country_iso2` from the `field_thera_trial_country` addressfield value array (D7 addressfield stores country as a 2-letter code already; the transformation needed is structural — pulling it out of the addressfield array into a flat property — not a code lookup).
  2. Normalize `field_thera_trial_sponsers` into a flat array of target term IDs regardless of whether the underlying field is single- or multi-value, so the process pipeline can use a single `migration_lookup` with consistent input shape.
  3. Leave date fields as raw unix timestamps — date formatting is handled in the process pipeline (`format_date`), not the source plugin, per migrate API convention (source plugins expose raw data; process plugins transform it).

## Migration YAML

- File: `modules/custom/brf_migrate/config/install/migrate_plus.migration.brf_node_clinical_trial.yml`.
- `id: brf_node_clinical_trial`
- `migration_group:` — align with existing therapeutics migration group (name TBD — see Gap 2).
- `source.plugin: brf_node_clinical_trial`
- `source.node_type: therapeutics_clinical_trial`
- `destination.plugin: entity:node`
- `destination.default_bundle: clinical_trial`
- `migration_dependencies.required:` — the therapeutics node migration ID (Gap 2).
- `migration_dependencies.optional:` — company term migration, diseases_and_conditions term migration, therapeutic_stage_status term migration (Gap 3).

## Implementation Approach

1. Confirm D11 `clinical_trial` content type field machine names against ALZF-566 (do not assume parity without verification).
2. Confirm and record the migration IDs for: therapeutics node migration, `company` taxonomy migration, `diseases_and_conditions` taxonomy migration, `therapeutic_stage_status` taxonomy migration.
3. Create `BrfNodeClinicalTrial` source plugin extending the project's D7 node source base, implementing the `prepareRow()` logic described above.
4. Write `migrate_plus.migration.brf_node_clinical_trial.yml` with the full process pipeline per the field mapping table.
5. Register the migration in the appropriate migration group config (or confirm it's auto-discovered via `config/install`).
6. Run against a copy of production D7 data for Kisunla (donanemab) and Leqembi nodes specifically, since these are called out in the ticket as the richest/most complex real-world cases (multi-phase trials, multi-sponsor trial).
7. Verify migrated output renders correctly in both consumers: the FE3 timeline visualization and the therapeutic detail page trial table (manual or automated check against D11 front end once available).
8. Add/verify migration rollback works cleanly (`drush migrate:rollback brf_node_clinical_trial`) before considering the migration production-ready.

## Confidence Scores (1 = low risk, 5 = high risk)

| Dimension | Score | Rationale |
|---|---|---|
| 1. Scope clarity | **3** | The 12 source fields and their types are fully enumerated and confirmed from D7 source code (via ALZF-577's investigation), which is unusually solid grounding. However, the D11 destination field names/types are not confirmed in this ticket — they're deferred to ALZF-566, which is referenced but not available for cross-checking. Acceptance criteria for the ticket itself (e.g., "done" conditions, whether both trial table and timeline consumers must be verified) are not stated. |
| 2. Technical complexity | **3** | Single node bundle, one source plugin, one migration YAML — contained in scope. Complexity comes from: three chained `migration_lookup` entity-reference dependencies, one addressfield-to-Address-module transform, and a required (non-nullable) node reference dependency, all of which are well-understood Drupal migrate API patterns but require careful sequencing. |
| 3. Data risk | **2** | This is a read-only migration from D7 into new D11 content — no existing D11 production data is overwritten (assuming a first run, not a re-run over live edited content). Risk is mainly around silent data loss/mis-mapping (e.g., wrong country code, dropped sponsor references) rather than corruption of existing data. Re-runs after D11 content has been manually edited would raise this score. |
| 4. Dependency risk | **4** | Hard-blocked on the therapeutics node migration completing successfully and correctly (explicitly called out in the ticket as a dependency). Also soft-blocked on three taxonomy migrations being in place for `migration_lookup` to resolve terms. None of these dependency migration IDs are confirmed in this ticket. If the therapeutics node migration changes its ID/bundle/key structure, this migration breaks silently at import time. |
| 5. Reversibility | **2** | Standard Drupal `migrate_plus` migrations support `migrate:rollback`, which removes all entities created by this migration ID cleanly, provided the migration map table is intact and no downstream content has been manually re-parented onto migrated trial nodes. Low risk as long as rollback is tested before go-live. |
| 6. Test coverage | **3** | Field-level mapping can be automatically verified (row counts, spot-checks against Kisunla/Leqembi source data, migrate status checks). However, verifying the two real consumers — FE3 timeline rendering and the therapeutic detail page trial table — requires the D11 front-end/theme layer to exist and likely needs manual or visual-regression verification rather than pure migration unit tests. |

## ADR Conflicts

None identified from the information available in this ticket. No architectural decision records were referenced or supplied for cross-checking; this should be re-verified against the project's actual ADR log (not visible in this ticket) before implementation, particularly for any existing conventions on migration group naming, source plugin base classes, or entity reference resolution strategy.

## Gaps in Acceptance Criteria

The ticket has no formal "Acceptance Criteria" section — only a Summary and D7 reference links. The following are needed before implementation can be considered complete, and are not stated anywhere in the ticket or its linked open question:

1. **No explicit acceptance criteria at all.** There is no checklist defining "done" for this story (e.g., "all clinical trial nodes migrate with 0 errors," "trial table on therapeutic detail page renders correctly for Kisunla and Leqembi").
2. **D11 destination field names are not defined in this ticket.** The note accompanying the ticket says to "assume" D7 field name parity, entity reference fields, and Address module for country — this is an assumption, not a confirmed spec, and must be validated against ALZF-566.
3. **No migration IDs given** for the required therapeutics node migration dependency or the three optional taxonomy term dependencies.
4. **No stated handling for edge cases**: unpublished trial nodes, trial nodes with a missing/deleted `field_thera_ref_therapeutic` target, trials with no sponsor, or historical/aborted trials that may need different display treatment.
5. **No performance/volume figures** — total node count for `therapeutics_clinical_trial` is not stated, so there's no way to gauge whether a high-water mark, batching, or dependent migration performance is a concern.
6. **No test/QA expectation** stated for confirming the FE3 timeline and the trial table both render correctly post-migration — this is implied by the ticket's stated purpose ("powers both...") but not made a testable criterion.
