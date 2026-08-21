# Tasks — ALZF-569: Clinical Trial node D7 to D11 migration

## 1. Prerequisites / confirm dependencies
- [ ] Confirm `brf_node_therapeutic` (or equivalent therapeutics node
      migration from ALZF-566) is implemented and importable in the target
      environment.
- [ ] Confirm taxonomy migrations exist and are importable:
      `brf_taxonomy_term_company`,
      `brf_taxonomy_term_diseases_and_conditions`,
      `brf_taxonomy_term_therapeutic_stage_status`.
- [ ] Confirm the D11 `clinical_trial` content type (ALZF-566) has all 12
      target fields created with the expected machine names and cardinality
      (in particular confirm `field_thera_trial_sponsers` is multi-value).
- [ ] Confirm no separate migration is needed for `therapeutics_timeline`
      (already answered "no" in ALZF-577) — no action item, documented for
      traceability only.

## 2. Source plugin
- [ ] Create `BrfNodeClinicalTrial` source plugin class extending the D7
      node source, filtering to bundle `therapeutics_clinical_trial`.
- [ ] Add source property/logic to flatten
      `field_thera_trial_country` addressfield down to ISO alpha-2 country
      code (`prepareRow` override or equivalent).
- [ ] Register plugin annotation (`@MigrateSource(id =
      "brf_node_clinical_trial")`) and verify it is discovered
      (`drush migrate:source-info` or plugin manager listing).

## 3. Migration configuration
- [ ] Create `brf_node_clinical_trial.yml` migration definition with:
  - [ ] `source` block pointing to `brf_node_clinical_trial` plugin.
  - [ ] `destination` block: `entity:node`, `default_bundle: clinical_trial`.
  - [ ] Direct-copy process mappings for `field_number_of_participants`,
        `field_thera_num_partic_actual`, `field_thera_trial_id`.
  - [ ] `format_date` process mappings for `field_ther_completion_date` and
        `field_thera_trial_dates`.
  - [ ] `static_map` boolean conversions for `field_thera_trial_aborted` and
        `field_thera_trial_has_result`.
  - [ ] `migration_lookup` mapping for `field_thera_ref_therapeutic` →
        `brf_node_therapeutic`.
  - [ ] `migration_lookup` mapping for `field_thera_ref_condition` →
        `brf_taxonomy_term_diseases_and_conditions`.
  - [ ] `migration_lookup` mapping for `field_therapeutic_stage` →
        `brf_taxonomy_term_therapeutic_stage_status`.
  - [ ] `sub_process` + `migration_lookup` mapping for multi-value
        `field_thera_trial_sponsers` → `brf_taxonomy_term_company`.
  - [ ] Country code mapping for `field_thera_trial_country` using the
        Address module's `country_code` subfield.
  - [ ] `migration_dependencies.required` listing the therapeutics node
        migration and all three taxonomy migrations.
  - [ ] `migration_tags` consistent with project conventions (e.g. `Drupal
        7`, `Content`, `Therapeutics`).

## 4. Local execution / dry run
- [ ] Run `drush migrate:status` to confirm `brf_node_clinical_trial`
      appears with correct dependency chain and row count estimate.
- [ ] Run dependencies first: `drush migrate:import
      brf_taxonomy_term_company brf_taxonomy_term_diseases_and_conditions
      brf_taxonomy_term_therapeutic_stage_status brf_node_therapeutic`.
- [ ] Run `drush migrate:import brf_node_clinical_trial`.
- [ ] Resolve any import errors (missing source fields, type mismatches,
      lookup failures) and re-run with `--update` as needed.

## 5. Validation against reference pages
- [ ] Validate Kisunla (donanemab) trials: all Phase 2 + 3 trials present
      with correct dates, participants (planned + actual), sponsor(s),
      stage, aborted/has-result flags, and NCT ID, matching
      https://www.alzforum.org/therapeutics/donanemab.
- [ ] Validate Leqembi trials: all Phase 1/2/3 trials present across
      multiple sponsors, confirming multi-value sponsor mapping works,
      matching https://www.alzforum.org/therapeutics/leqembi.
- [ ] Spot-check country field renders correctly via Address module widget/
      formatter for at least one trial with a populated
      `field_thera_trial_country`.
- [ ] Run a data quality query for migrated clinical trial nodes with empty
      `field_thera_ref_therapeutic` / `field_thera_ref_condition` /
      `field_thera_trial_sponsers` and confirm each is a genuine source gap
      (not a migration bug).

## 6. Downstream integration check
- [ ] Confirm FE3 timeline visualization renders using only migrated
      `clinical_trial` node data (no missing data dependency on
      `therapeutics_timeline`).
- [ ] Confirm the trial table on therapeutic detail pages renders correctly
      from migrated data for both reference therapeutics.

## 7. Documentation / wrap-up
- [ ] Document the field mapping table (D7 → D11) in the migration module's
      README or migration docs, if the project maintains one.
- [ ] Link this migration's completion back to ALZF-577 as the closing
      confirmation that no separate `therapeutics_timeline` migration is
      required.
- [ ] Mark ALZF-569 ready for code review once import runs cleanly end to
      end on a full dataset copy (not just the two reference therapeutics).
