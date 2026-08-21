# Technical Design: ALZF-569 — Clinical Trial Node D7 to D11 Migration

## Data Model

### D7 Source: `therapeutics_clinical_trial` node bundle (12 fields)

| D7 Field | Type | Maps to D11 | Notes |
|---|---|---|---|
| `field_number_of_participants` | integer | `field_number_of_participants` | Direct copy |
| `field_thera_num_partic_actual` | integer | `field_thera_num_partic_actual` | Direct copy |
| `field_ther_completion_date` | datestamp | `field_ther_completion_date` | Unix timestamp → date |
| `field_thera_trial_dates` | datestamp | `field_thera_trial_dates` | Unix timestamp → date |
| `field_thera_trial_id` | text | `field_thera_trial_id` | Direct copy (NCT ID string) |
| `field_thera_trial_sponsers` | entityreference → company term | `field_thera_trial_sponsers` | `migration_lookup` on company tax migration |
| `field_thera_ref_therapeutic` | entityreference → therapeutics node | `field_thera_ref_therapeutic` | `migration_lookup` on therapeutics node migration (ALZF-???), **hard dependency** |
| `field_thera_ref_condition` | entityreference → diseases_and_conditions term | `field_thera_ref_condition` | `migration_lookup` on conditions taxonomy migration |
| `field_thera_country` | addressfield | `field_thera_country` | Country code only — extract `country` sub-property of D7 addressfield |
| `field_therapeutic_stage` | entityreference → therapeutic_stage_status term | `field_therapeutic_stage` | `migration_lookup` on stage taxonomy migration |
| `field_thera_trial_aborted` | boolean | `field_thera_trial_aborted` | Direct copy |
| `field_thera_trial_has_result` | boolean | `field_thera_trial_has_result` | Direct copy |

### Source Plugin: `BrfNodeClinicalTrial`

```php
// src/Plugin/migrate/source/BrfNodeClinicalTrial.php
// Extends \Drupal\node\Plugin\migrate\source\d7\Node
// Annotation: @MigrateSource(id = "brf_node_clinical_trial")
// Override fields() to declare all 12 custom CCK fields
// Override query() to restrict to node_type = 'therapeutics_clinical_trial'
```

Key method overrides:
- `query()`: `WHERE n.type = 'therapeutics_clinical_trial'`
- `fields()`: return associative array of all 12 field machine names with descriptions
- `prepareRow()`: flatten addressfield country sub-property into a simple `country_code` column for easier process plugin consumption

### Migration YAML Structure

```yaml
# config/install/migrate_plus.migration.brf_node_clinical_trial.yml
id: brf_node_clinical_trial
label: 'Clinical Trial nodes (D7 → D11)'
migration_group: therapeutics
migration_dependencies:
  required:
    - brf_node_therapeutics          # parent therapeutic node must exist first
    - brf_taxonomy_company           # sponsor lookup
    - brf_taxonomy_condition         # condition lookup
    - brf_taxonomy_therapeutic_stage # stage lookup

source:
  plugin: brf_node_clinical_trial
  key: d7_database
  node_type: therapeutics_clinical_trial

process:
  type:
    plugin: default_value
    default_value: clinical_trial    # D11 content type machine name — confirm ALZF-566
  title: title
  uid:
    plugin: migration_lookup
    migration: brf_user
    source: node_uid
  status: status
  created: created
  changed: changed
  field_number_of_participants: field_number_of_participants/0/value
  field_thera_num_partic_actual: field_thera_num_partic_actual/0/value
  field_ther_completion_date/value:
    plugin: format_date
    from_format: U
    to_format: Y-m-d
    source: field_ther_completion_date/0/value
  field_thera_trial_dates/value:
    plugin: format_date
    from_format: U
    to_format: Y-m-d
    source: field_thera_trial_dates/0/value
  field_thera_trial_id: field_thera_trial_id/0/value
  field_thera_trial_sponsers/target_id:
    plugin: migration_lookup
    migration: brf_taxonomy_company
    source: field_thera_trial_sponsers/0/tid
  field_thera_ref_therapeutic/target_id:
    plugin: migration_lookup
    migration: brf_node_therapeutics
    source: field_thera_ref_therapeutic/0/nid
  field_thera_ref_condition/target_id:
    plugin: migration_lookup
    migration: brf_taxonomy_condition
    source: field_thera_ref_condition/0/tid
  field_thera_country/country_code: country_code  # from prepareRow() flattening
  field_therapeutic_stage/target_id:
    plugin: migration_lookup
    migration: brf_taxonomy_therapeutic_stage
    source: field_therapeutic_stage/0/tid
  field_thera_trial_aborted: field_thera_trial_aborted/0/value
  field_thera_trial_has_result: field_thera_trial_has_result/0/value

destination:
  plugin: entity:node
  default_bundle: clinical_trial
```

## Risk Scores (1=low, 5=high)

| Dimension | Score | Notes |
|---|---|---|
| Scope clarity | 3 | **3** — Summary is clear but zero acceptance criteria in ticket. No stated requirements for error handling, orphan records, rollback, or what "done" looks like. ALZF-577 is resolved but not formally closed. |
| Technical complexity | 3 | **3** — 12 fields, 4 entity reference lookups with migration dependency chain, 1 addressfield sub-property extraction, datestamp formatting. Not unusual complexity for this project's migration pattern but non-trivial. |
| Data risk | 4 | **4** — Touches production node content on a D7 database. Migration run against production data. Rollback possible (`drush migrate:rollback`) but recreating exact prior state requires full backup + manual verification. |
| Dependency risk | 4 | **4** — Hard dependency on therapeutics node migration (migration ID unconfirmed), three taxonomy migrations (IDs unconfirmed), and ALZF-566 (D11 content type field names). If any upstream migration is incomplete or mis-named, all 4 entity reference lookups silently produce NULL. |
| Reversibility | 2 | **2** — `drush migrate:rollback brf_node_clinical_trial` deletes migrated nodes cleanly. Migrate module tracks what it created. Straightforward rollback. |
| Test coverage | 3 | **3** — Migrate has kernel test infrastructure (`MigrateSourceTestBase`, `MigrateTestBase`). Kernel test with fixture D7 data is feasible and standard. Manual spot-check against D7 live data required for addressfield and entity ref fields. |

## ADR Conflicts

- None detected from available context — no ADR files present in the experiment directory. Check project ADR directory for decisions on: D7→D11 migration architecture, database connection naming convention (`key: d7_database`), Migrate Plus vs core migrate preference, and content type naming.

## Gaps in Acceptance Criteria

The ticket has **no stated acceptance criteria**. The following are required before implementation and currently missing:

1. **No "done" definition** — what constitutes a passing migration? Node count parity? Specific field values spot-checked? Full entity reference resolution verified?
2. **No error threshold** — how many failed/skipped rows are acceptable? 0%? Some percentage?
3. **No rollback requirement** — is rollback from production a requirement, or is this dev/staging only initially?
4. **D11 content type field names not confirmed** — ALZF-566 not provided; all D11 field machine names assumed to mirror D7. If they differ, process YAML breaks silently.
5. **Migration IDs for dependency chain not specified** — ALZF-569 can't declare `migration_dependencies.required` without knowing the exact migration ID strings of therapeutics, company, condition, and stage migrations.
6. **Sponsor cardinality not specified** — if `field_thera_trial_sponsers` is multi-value in D7, YAML needs `iterator` plugin; if single-value, current mapping is correct.
