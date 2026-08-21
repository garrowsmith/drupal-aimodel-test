# Proposal: ALZF-569 — Clinical Trial Node D7 to D11 Migration

## Summary

Create a `BrfNodeClinicalTrial` Migrate source plugin and accompanying migration YAML to move `therapeutics_clinical_trial` nodes from D7 to D11. All 12 data fields on the bundle must be mapped: two integers (participant counts), two datestamps (start/completion dates), one text field (NCT trial ID), four entity references (sponsor company taxonomy, parent therapeutic node, condition term, trial stage term), one addressfield (country only, ISO 3166-1 alpha-2), and two booleans (aborted, has_result). The migration must run after the therapeutics node migration (declared dependency) and after the relevant taxonomy migrations for company, diseases_and_conditions, and therapeutic_stage_status terms.

**Resolution of ALZF-577:** No separate migration plugin is needed for `therapeutics_timeline` content. Confirmed from D7 source: `therapeutics_timeline` nodes are URL anchors only — `body` is always NULL across all 16 nodes, and the timeline visualisation (FE3) reads exclusively from `therapeutics_clinical_trial` fields. Migrating this ticket (ALZF-569) is sufficient to power the timeline.

## Alternative Approaches

### Option A — Custom source plugin + YAML (recommended)
Write a PHP source plugin (`BrfNodeClinicalTrial`) extending `DrupalNode` with field-level property definitions and process plugins in YAML for all 12 fields. Follows the pattern established by other therapeutics migrations in this project.

**Tradeoffs:** More code than Option B, but gives full control over field discovery, allows custom process plugins (e.g. for addressfield country extraction), and matches the architecture of sibling migrations (consistency, code review easier).

### Option B — Generic `d7_node` migration with YAML process overrides only
Use Drupal core's built-in `d7_node` source plugin with a thick YAML migration definition overriding process for custom fields. No custom PHP class.

**Tradeoffs:** Less PHP, but `d7_node` lacks field-level type declarations for custom CCK fields — makes addressfield country extraction and entity reference stub handling harder to control. Higher risk of silent data loss on complex field types.

### Option C — Migrate Plus migration group with shared config
Bundle this migration with the therapeutics migration in a `migrate_plus.migration_group.therapeutics.yml` group so the full group can be run together (drush migrate:import --group=therapeutics).

**Tradeoffs:** Additive to Option A or B, not an alternative — worth doing regardless for operational sanity. No code cost, pure config.

## Recommended Approach

**Option A + Option C.** Custom source plugin provides reliable field discovery and is consistent with the project's existing pattern. Migrate Plus group provides operational convenience.

## Open Questions

1. **D11 field machine names for `clinical_trial` content type (ALZF-566 dependency):** The D11 content type is defined in ALZF-566 which is not provided here. We assume field names mirror D7 where possible, but this must be confirmed before process plugin mapping is written. Blocked until ALZF-566 is complete/confirmed.

2. **Sponsor cardinality:** `field_thera_trial_sponsers` is an entity reference in D7 — is this single-value or multi-value? The D7 field config must be checked; if multi-value, the process plugin needs `iterator` or a custom handler.

3. **Company taxonomy migration ID:** The process plugin for `field_thera_trial_sponsers` needs the migration ID of the company taxonomy migration to use `migration_lookup`. That migration ID is not stated in this ticket.

4. **Orphan handling on entity references:** If a referenced therapeutic node or taxonomy term has not yet been migrated (e.g. migration order issue), `migration_lookup` returns NULL by default. Should orphan clinical trial nodes be skipped, stubbed, or imported with NULL references? Not specified in AC.

5. **Node count and rollback safety:** How many `therapeutics_clinical_trial` nodes exist in D7 production? Needed to validate a full import run and to estimate rollback risk.
