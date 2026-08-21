# Implementation Tasks: ALZF-569 — Clinical Trial Node D7 to D11 Migration

Ordered by dependency — each task must complete before dependent tasks begin.

**BLOCKED until resolved:**
- ALZF-566 must confirm D11 `clinical_trial` content type field machine names before task 5 onward
- Upstream migration IDs (therapeutics, company, condition, stage) must be confirmed before task 3

---

1. **Confirm D11 content type field names from ALZF-566** — read the D11 `clinical_trial` content type config (or ALZF-566 spec) and confirm each of the 12 D7 field machine names has a D11 counterpart; document any renames. `S`

2. **Confirm D7 `field_thera_trial_sponsers` cardinality** — query D7 `field_config` for `field_thera_trial_sponsers` cardinality value; update design if multi-value (iterator plugin needed). `S`

3. **Identify and document upstream migration IDs** — find the migration IDs for: therapeutics node migration, company taxonomy migration, diseases_and_conditions taxonomy migration, therapeutic_stage_status taxonomy migration; record in ALZF-569 ticket or migration group config. `S`

4. **Create `BrfNodeClinicalTrial` source plugin class** in `src/Plugin/migrate/source/BrfNodeClinicalTrial.php` extending `\Drupal\node\Plugin\migrate\source\d7\Node`; override `query()` to restrict to `therapeutics_clinical_trial`, `fields()` to declare all 12 CCK fields, and `prepareRow()` to flatten addressfield country sub-property. `M`

5. **Write `migrate_plus.migration.brf_node_clinical_trial.yml`** in `config/install/` with source plugin, all 12 field process mappings, datestamp formatters, migration_lookup for all 4 entity references, and `migration_dependencies.required` listing all upstream migrations confirmed in task 3. `M`

6. **Write `migrate_plus.migration_group.therapeutics.yml`** if not already present — add `brf_node_clinical_trial` to the therapeutics migration group. `S`

7. **Write kernel test with D7 fixture data** in `tests/src/Kernel/Migrate/d7/MigrateClinicalTrialTest.php` covering: integer fields, datestamp conversion, addressfield country extraction, boolean fields, entity reference lookups against stub migration map. `L`

8. **Run migration against development database** — `drush migrate:import brf_node_clinical_trial --feedback=100` against D7 dev snapshot; check node count, inspect sample records for each field type. `S` (depends on 4, 5)

9. **Verify entity reference resolution for all 4 lookup fields** — spot-check 5 migrated nodes in D11 and confirm `field_thera_ref_therapeutic`, `field_thera_trial_sponsers`, `field_thera_ref_condition`, `field_therapeutic_stage` all resolve to correct D11 entities; document any NULL/orphan records. `S`

10. **Verify timeline visualisation (FE3) renders correctly** — load a D11 therapeutics detail page that uses timeline data; confirm clinical trial nodes appear in the timeline chart using migrated field data (validates ALZF-577 conclusion that no separate plugin is needed). `S`

11. **Run `drush migrate:rollback brf_node_clinical_trial`** on dev, confirm all migrated nodes deleted, re-import to confirm idempotency. `S`

12. **Export and commit all config** — `drush cex -y`, stage `config/install/migrate_plus.migration.brf_node_clinical_trial.yml`, `config/install/migrate_plus.migration_group.therapeutics.yml`; verify config hash matches what was imported. `S`

13. **Document migration run command in team runbook** — add `drush migrate:import brf_node_clinical_trial --group=therapeutics` with pre-conditions (upstream migrations complete) to the D7→D11 migration runbook. `S`
