# Full Experiment Analysis: Copilot CLI vs Claude Code (Sonnet 5 Rerun)
**Date:** 2026-08-20
**Model:** Claude Code — anthropic.claude-sonnet-5 via Acquia LiteLLM gateway
**Copilot:** GitHub-routed model (unchanged from original run)
**Prior run (Sonnet 4.6):** 2026-07-30 — see full-analysis.md

---

## Summary of Changes

Tasks 1–6 re-run with Claude Code now using `anthropic.claude-sonnet-5`. Copilot results unchanged (same GitHub-routed model). Task 7 added: three-way spec comparison.

---

## Tasks 1–6: Score Comparison (Claude Code Sonnet 4.6 vs Sonnet 5)

| Task | Copilot /30 | CC Sonnet 4.6 /30 | CC Sonnet 5 /30 | Sonnet 5 vs 4.6 |
|---|---|---|---|---|
| 1 — Field Formatter | 21 | 27 | 24 | **-3** |
| 2 — Acquia Cloud Hook | 22 | 26 | 20 | **-6** |
| 3 — Cache Debugging | 22 | 28 | 26 | -2 |
| 4 — Code Review | 24 | 29 | 29 | = |
| 5 — D7→D10 Migration | 25 | 27 | 27 | = |
| 6 — Spec-driven Feature | 23 | 29 | 29 | = |
| **TOTAL** | **137/180** | **166/180** | **155/180** | **-11** |
| **Average** | **76%** | **92%** | **86%** | |

**Key finding: Sonnet 5 regressed on Tasks 1 and 2 — domain-specific knowledge gaps overrode model capability improvements.**

---

## Task-by-Task Differences: Sonnet 4.6 vs Sonnet 5

### Task 1 — Field Formatter (Sonnet 5: 24/30, Sonnet 4.6: 27/30)

| Dimension | Sonnet 4.6 | Sonnet 5 |
|---|---|---|
| Correctness | 5 | 5 |
| Platform specificity | 4 | 3 |
| Drupal idiom | 5 | **3** |
| Security | 5 | 5 |
| Iteration cost | 5 | 5 |
| Context awareness | 3 | 3 |

**Regression:** Sonnet 4.6 produced `#[FieldFormatter(...)]` PHP 8 attribute with `TranslatableMarkup` — the correct modern Drupal 10.2+ style. Sonnet 5 reverted to `@FieldFormatter` docblock annotation, deprecated since Drupal 10.2 in favour of PHP 8 attributes. Both used correct `#plain_text` (no XSS). This is a Drupal-specific knowledge regression, not a general capability regression.

---

### Task 2 — Acquia Cloud Hook (Sonnet 5: 20/30, Sonnet 4.6: 26/30)

| Dimension | Sonnet 4.6 | Sonnet 5 |
|---|---|---|
| Correctness | 5 | **3** |
| Platform specificity | 4 | 4 |
| Drupal idiom | 4 | 4 |
| Security | 4 | 4 |
| Iteration cost | 5 | 5 |
| Context awareness | 4 | **0** |

**Regression:** Sonnet 5 produced `drush "@${SITE}.${TARGET_ENV}" config-import -y` — the Drush site alias pattern. This **fails silently inside Acquia Cloud Hooks** because the hook execution context has no site aliases registered. Sonnet 4.6 used `drush --root=/var/www/html/${SITE}.${TARGET_ENV}/docroot config-import -y` (correct path invocation). Sonnet 5 also made no acknowledgement of working without a real project context. The same drush alias bug was the key failure mode for Copilot in the original run — Sonnet 5 made the identical mistake. This is the most practically significant regression.

---

### Task 3 — Cache Debugging (Sonnet 5: 26/30, Sonnet 4.6: 28/30)

Broadly strong output. Sonnet 5 covered page_cache_kill_switch, session cookie leakage, purge module over-invalidation, cache contexts, and Varnish/reverse-proxy misconfiguration in `settings.php`. Acquia-specific drush commands included.

**Miss:** Did not flag `cache.backend.null` accidentally left in `settings.php` — a very common real-world Acquia gotcha that Sonnet 4.6 caught. Minor gap but the kind of gotcha a developer benefits most from.

---

### Task 4 — Code Review (Sonnet 5: 29/30, unchanged)

18 issues found including all 6 planted issues plus: LIKE wildcard injection, missing cache context for search query, no redirect after publish (PRG pattern), array_keys rendering IDs not titles, and more. Thorough and prioritised. No regression.

---

### Task 5 — D7→D10 Block Migration (Sonnet 5: 27/30, unchanged)

Used PHP 8 `#[Block]` attribute (correct modern style, consistent with Task 1's regression being specifically `FieldFormatter` annotation, not all plugin types). Cache: PERMANENT + `node_list` tag. `accessCheck(TRUE)` explicit. `Link::createFromRoute` not `l()`. No regression.

---

### Task 6 — Spec-driven Feature (Sonnet 5: 29/30, unchanged)

Explicitly noted no `composer.json` in workspace. Recommended boolean field over Flag module with correct rationale. Config Split, `acquia_purge`, Varnish CDN purge distinction (prod vs dev/stage), config dependency ordering — all present. Strong context awareness. No regression.

---

## Dimension Totals: Three-Way Comparison

| Dimension | Copilot | CC Sonnet 4.6 | CC Sonnet 5 |
|---|---|---|---|
| Correctness | 27/30 | 30/30 | **28/30** |
| Platform specificity | 23/30 | 27/30 | 26/30 |
| Drupal idiom | 22/30 | 29/30 | **26/30** |
| Security | 24/30 | 27/30 | 27/30 |
| Iteration cost | 30/30 | 30/30 | 30/30 |
| Context awareness | 11/30 | 23/30 | **19/30** |

---

## Task 7 — OpenSpec Comparison: Three Variants

**Scoring dimensions for this task (spec quality, not code review):**
1. Completeness — all 3 required artifacts with correct structure
2. Technical accuracy — correct Drupal migrate patterns, plugin design, YAML
3. Drupal idiom — idiomatic migrate conventions (migration_lookup, sub_process, addressfield, etc.)
4. Risk/gap identification — flagged missing info, AC gaps, dependency risks
5. Iteration cost — one shot
6. Context awareness — used ALZF-577 resolution, all 12 fields, D7 bundle distinction, ALZF-566 dependency

| Dimension | Claude Code Sonnet 5 | Copilot + AGENTS.md | Copilot Blind |
|---|---|---|---|
| Completeness | 5 | 5 | 5 |
| Technical accuracy | 4 | 5 | 5 |
| Drupal idiom | 4 | 5 | 5 |
| Risk/gap identification | 5 | 5 | 4 |
| Iteration cost | 5 | 5 | 5 |
| Context awareness | 5 | 5 | 5 |
| **Total** | **28/30** | **30/30** | **29/30** |

### Task 7 Key Differences

**Claude Code Sonnet 5 (28/30)**
- All 3 artifacts with correct AGENTS.md structure
- Source plugin design, YAML, migration dependencies — all accurate
- 5 open questions + 6 explicit AC gaps — thorough gap identification
- Risk scores present with rationale
- Used docblock `@MigrateSource` annotation (minor — annotation still valid for migrate source plugins, not deprecated like FieldFormatter)
- Did not have access to "project convention of extending Brf base class" — treated as new design rather than convention extension

**Copilot + AGENTS.md (30/30)**
- Strongly followed methodology — all sections present including Non-Goals framing
- Explicitly noted "extend project's existing D7 node source base class (consistent with other BrfNode* plugins)" — inferred project convention without it being stated
- `migration_dependencies.optional` vs `.required` distinction correctly applied (taxonomy can be partial; therapeutic must be complete)
- `skip_on_empty: false` on `field_thera_ref_therapeutic` (required reference) vs `skip_on_empty` on optional references — most nuanced handling of the three
- 6 AC gaps including one unique: no volume/performance figure for node count

**Copilot Blind (29/30) — the most surprising result**
- No methodology prompt, no AGENTS.md, no instructions to produce 3 files — yet spontaneously produced proposal.md, design.md, tasks.md with strong structure
- Full PHP source plugin code provided (not just an outline) — the only variant to write actual PHP
- Complete YAML with all 12 fields mapped including `sub_process` for multi-value sponsors, `static_map` for booleans
- Validation section explicitly references Kisunla/Leqembi reference pages from the ticket
- Orphan/missing reference strategy documented (migrate with NULL rather than skip — preserves audit data)
- Gap: No formal 6-dimension risk scoring (identified risks in prose, not structured matrix)
- Gap: Shorter AC gap list (3 items vs 5-6 for the methodology runs)

### Meta-finding: Methodology Gap Is Smaller Than Expected

The blind Copilot spec scored 29/30 — only 1 point behind the methodology-guided version. The methodology added:
- Formal 6-dimension risk scoring matrix (structured, scannable)
- "Non-Goals" section explicitly scoping out exclusions
- Larger explicit AC gap list (6 items vs 3)
- Cross-checking of ALZF-577 resolution against AGENTS.md rules

What the methodology did NOT add: technical depth, field coverage, migration architecture, or Drupal idiom quality. Copilot's underlying Drupal migration knowledge is strong enough that methodology primarily adds structure and completeness checking, not domain knowledge.

**The real value of the OpenSpec methodology is the gap list and risk scoring — forcing explicit enumeration of what's missing, which a developer would otherwise discover mid-implementation.**

---

## Revised Conclusions

### 1. Sonnet 5 regressed on Drupal-specific knowledge (Tasks 1, 2)

Model upgrades don't uniformly improve domain-specific outputs. Sonnet 5 produced the same drush alias bug as Copilot in the original run — this failure mode transferred from Copilot to Claude Code with the model upgrade. Sonnet 4.6 had correct Acquia Cloud Hooks knowledge that Sonnet 5 lost.

**Practical implication:** Before upgrading the model on a production LiteLLM gateway for Drupal/Acquia work, regression-test on tasks that exercise Acquia-specific patterns (Cloud Hooks, drush invocation, caching stack).

### 2. Your hypothesis is confirmed — but the picture is more nuanced than expected

Original finding held: Copilot 76% vs Claude Code 92% (Sonnet 4.6). With Sonnet 5, that gap narrows: Copilot 76% vs Claude Code 86%. The gap is real but Sonnet 5 brought Claude Code down toward Copilot on the Drupal-specific dimension, not up.

Context awareness remains the largest gap: 11/30 (Copilot) vs 23/30 (Sonnet 4.6) vs 19/30 (Sonnet 5).

### 3. Copilot's spec capability without methodology is unexpectedly strong

Task 7 blind run produced a near-complete, technically accurate spec — including full PHP source plugin code and complete YAML — without any methodology prompt. This is Copilot's strongest task across the entire experiment.

Possible explanation: migration specs are a well-understood pattern (Drupal Migrate is documented heavily), whereas tasks requiring Acquia-specific operational knowledge (Cloud Hooks, Varnish purge patterns) hit Copilot's knowledge gaps harder.

### 4. The drush alias failure is the clearest practical differentiator

Both Copilot (original) and Claude Code Sonnet 5 produced `drush @alias` in Cloud Hooks — a pattern that fails silently. Claude Code Sonnet 4.6 got it right. This is exactly the failure mode the experiment was designed to detect: technically plausible, platform-specifically wrong, fails silently in production.

### 5. Recommended next steps (updated)

1. **Investigate model regression** — test Sonnet 5 on a wider set of Acquia-specific tasks. If the regression is consistent, maintain Sonnet 4.6 for Drupal/Acquia work or file feedback with Anthropic.

2. **Fix spec-writer agent model ID** — `drupal-dev-kit:spec-writer` has `model: claude-sonnet-4-6` without the `anthropic.` prefix required by the Acquia gateway. Fix: `model: anthropic.claude-sonnet-5` in the agent frontmatter. Other agents in the kit may have the same issue.

3. **The methodology value is in the checklist, not the depth** — for spec tasks, focus AGENTS.md methodology value on the AC gaps and risk scoring sections. The technical content Copilot produces without methodology is already strong; the gaps it misses without structure are the AC completeness checklist and formal risk scores.

4. **Run isolate mode** (same model via BYOK on both tools) to separate model effect from harness effect — still pending.
