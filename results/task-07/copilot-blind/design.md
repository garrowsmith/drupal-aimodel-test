# Design — ALZF-569: Clinical Trial node D7 to D11 migration

## 1. Overview

Two artifacts are produced:

1. `BrfNodeClinicalTrial` — a custom source plugin (PHP), extending the
   project's base D7 node source plugin, that exposes
   `therapeutics_clinical_trial` node data (including any field prep needed
   beyond what core `d7_node` provides).
2. `brf_node_clinical_trial.yml` — the migration configuration wiring the
   source plugin to process pipelines and the `entity:node` destination
   plugin for D11 bundle `clinical_trial`.

Both live in the project's custom migration module, following the existing
pattern used for other `Brf*` source plugins/migrations in this codebase
(e.g. the therapeutics node migration).

## 2. Source plugin: `BrfNodeClinicalTrial`

```php
namespace Drupal\brf_migrate\Plugin\migrate\source;

use Drupal\node\Plugin\migrate\source\d7\Node;

/**
 * @MigrateSource(
 *   id = "brf_node_clinical_trial",
 *   source_module = "node"
 * )
 */
class BrfNodeClinicalTrial extends Node {

  public function query() {
    $query = parent::query();
    // Restrict to the clinical trial bundle explicitly (defense in depth —
    // migration YAML also filters via source.constants/process, but the
    // query-level filter keeps counts and previews accurate).
    $query->condition('n.type', 'therapeutics_clinical_trial');
    return $query;
  }

  public function fields() {
    $fields = parent::fields();
    $fields['field_thera_trial_country_code'] = $this->t('ISO country code for trial location');
    return $fields;
  }

  public function prepareRow(Row $row) {
    if (parent::prepareRow($row) === FALSE) {
      return FALSE;
    }

    // Flatten the addressfield array down to the ISO alpha-2 country code
    // only; D7 addressfield stores a structured array even when only the
    // country is populated.
    $address = $row->getSourceProperty('field_thera_trial_country');
    $country_code = NULL;
    if (!empty($address[0]['country'])) {
      $country_code = $address[0]['country'];
    }
    $row->setSourceProperty('field_thera_trial_country_code', $country_code);

    return TRUE;
  }

}
```

Notes:
- Extending the core `d7_node` source (rather than reimplementing) means we
  automatically inherit multi-value CCK field extraction, translation
  handling, and the standard `nid`/`vid` identifiers — we only add the
  address-flattening convenience property, since Migrate's `sub_process` /
  `extract` process plugins can technically read nested arrays, but a
  flattened source property keeps the YAML simpler and matches how other
  address-derived fields are handled elsewhere in this codebase.
- If team convention requires *no* custom PHP beyond a thin subclass (i.e.
  flattening is done entirely in process plugins), the `prepareRow` override
  can be dropped in favor of `process: field_thera_trial_country: plugin:
  extract, index: [0, country]` directly in YAML. Either approach is valid;
  the plugin above is provided as the safer default given inconsistent
  addressfield structures observed in D7 exports.

## 3. Migration YAML: `brf_node_clinical_trial.yml`

```yaml
id: brf_node_clinical_trial
label: 'Therapeutics: Clinical Trial nodes (D7 -> D11)'
migration_tags:
  - Drupal 7
  - Content
  - Therapeutics
source:
  plugin: brf_node_clinical_trial
  node_type: therapeutics_clinical_trial
destination:
  plugin: 'entity:node'
  default_bundle: clinical_trial
process:
  nid: nid
  vid: vid
  langcode:
    plugin: default_value
    source: language
    default_value: en
  title: title
  uid: node_uid
  status: status
  created: created
  changed: changed

  # --- Scalar / simple fields ---
  field_number_of_participants: field_number_of_participants
  field_thera_num_partic_actual: field_thera_num_partic_actual

  field_ther_completion_date:
    plugin: format_date
    from_format: 'Y-m-d H:i:s'
    to_format: 'Y-m-d'
    source: field_ther_completion_date

  field_thera_trial_dates:
    plugin: format_date
    from_format: 'Y-m-d H:i:s'
    to_format: 'Y-m-d'
    source: field_thera_trial_dates

  field_thera_trial_id: field_thera_trial_id

  field_thera_trial_aborted:
    plugin: static_map
    source: field_thera_trial_aborted
    map:
      0: false
      1: true
    default_value: false

  field_thera_trial_has_result:
    plugin: static_map
    source: field_thera_trial_has_result
    map:
      0: false
      1: true
    default_value: false

  # --- Address (country only) ---
  field_thera_trial_country/country_code: field_thera_trial_country_code

  # --- Entity reference: parent therapeutic node ---
  field_thera_ref_therapeutic:
    plugin: migration_lookup
    migration: brf_node_therapeutic
    source: field_thera_ref_therapeutic

  # --- Entity reference: condition taxonomy term ---
  field_thera_ref_condition:
    plugin: migration_lookup
    migration: brf_taxonomy_term_diseases_and_conditions
    source: field_thera_ref_condition

  # --- Entity reference: sponsor(s), multi-value ---
  field_thera_trial_sponsers:
    plugin: sub_process
    source: field_thera_trial_sponsers
    process:
      target_id:
        plugin: migration_lookup
        migration: brf_taxonomy_term_company
        source: tid

  # --- Entity reference: therapeutic stage/status term ---
  field_therapeutic_stage:
    plugin: migration_lookup
    migration: brf_taxonomy_term_therapeutic_stage_status
    source: field_therapeutic_stage

migration_dependencies:
  required:
    - brf_node_therapeutic
    - brf_taxonomy_term_diseases_and_conditions
    - brf_taxonomy_term_company
    - brf_taxonomy_term_therapeutic_stage_status
  optional: []
```

### Field mapping table (D7 → D11)

| D7 field                          | D7 type                          | D11 field                     | Process notes |
|------------------------------------|-----------------------------------|--------------------------------|---------------|
| `field_number_of_participants`     | integer                           | `field_number_of_participants` | direct copy |
| `field_thera_num_partic_actual`    | integer                           | `field_thera_num_partic_actual`| direct copy |
| `field_ther_completion_date`       | datestamp                         | `field_ther_completion_date`   | `format_date` |
| `field_thera_trial_dates`          | datestamp                         | `field_thera_trial_dates`      | `format_date` |
| `field_thera_trial_id`             | text (NCT ID)                     | `field_thera_trial_id`         | direct copy |
| `field_thera_trial_sponsers`       | entityreference → company (multi) | `field_thera_trial_sponsers`   | `sub_process` + `migration_lookup` |
| `field_thera_ref_therapeutic`      | entityreference → therapeutics    | `field_thera_ref_therapeutic`  | `migration_lookup` |
| `field_thera_ref_condition`        | entityreference → diseases_and_conditions | `field_thera_ref_condition` | `migration_lookup` |
| `field_thera_trial_country`        | addressfield (country only)       | `field_thera_trial_country`    | flattened to `country_code` subfield via Address module |
| `field_therapeutic_stage`          | entityreference → therapeutic_stage_status | `field_therapeutic_stage` | `migration_lookup` |
| `field_thera_trial_aborted`        | boolean (0/1)                     | `field_thera_trial_aborted`    | `static_map` to true/false |
| `field_thera_trial_has_result`     | boolean (0/1)                     | `field_thera_trial_has_result` | `static_map` to true/false |

## 4. Migration dependency ordering

```
brf_taxonomy_term_company              ─┐
brf_taxonomy_term_diseases_and_conditions├─▶ brf_node_therapeutic ─▶ brf_node_clinical_trial
brf_taxonomy_term_therapeutic_stage_status┘
```

`brf_node_clinical_trial` declares `migration_dependencies.required` on
`brf_node_therapeutic` and all three taxonomy migrations. This guarantees:
- Drush `migrate:import` respects execution order automatically when running
  the full migration group.
- `migration_lookup` calls resolve to already-migrated destination IDs rather
  than returning NULL and leaving broken references.

## 5. Handling missing / unresolved references

- If `field_thera_ref_therapeutic` fails to resolve (source therapeutic
  missing or not yet migrated), `migration_lookup` returns `NULL` for that
  process pipeline. We do **not** skip the row outright — a trial without a
  resolvable parent is still worth capturing for audit — so no
  `skip_on_empty` is applied; the target field is simply left empty and the
  row still migrates. QA validation (section 6) will surface any clinical
  trial nodes with an empty `field_thera_ref_therapeutic` as a data quality
  signal to investigate, without blocking the rest of the import.
- Multi-value sponsor references that fail to resolve are dropped from the
  `sub_process` output array individually (a trial keeps its other valid
  sponsors) rather than failing the whole field.

## 6. Validation approach

1. Row count parity: number of migrated `clinical_trial` nodes equals number
   of D7 `therapeutics_clinical_trial` nodes (`migrate:status
   brf_node_clinical_trial`).
2. Spot-check against reference pages:
   - Kisunla (donanemab): verify all Phase 2 + 3 trials appear with correct
     dates, participant counts, sponsors, and stage.
   - Leqembi: verify Phase 1/2/3 trials across multiple sponsors resolve
     correctly, exercising the multi-value sponsor `sub_process` mapping.
3. Referential integrity check: query migrated `clinical_trial` nodes for any
   with empty `field_thera_ref_therapeutic`, `field_thera_ref_condition`, or
   `field_thera_trial_sponsers` and cross-reference against the D7 source to
   confirm these are genuine source-data gaps, not migration bugs.
4. Confirm FE3 timeline and the therapeutic detail page trial table render
   correctly from migrated data with no additional backend changes, closing
   out the scope boundary established by ALZF-577.

## 7. Out of scope reaffirmed

Per ALZF-577's confirmed answer, `therapeutics_timeline` (D7 bundle) requires
no migration plugin — its only non-null field
(`field_thera_targettherapy_type`) is a display-time grouping/anchor value
derivable from the therapeutics node's own `field_thera_target_type`, which is
migrated as part of the therapeutics node migration, not this ticket.
