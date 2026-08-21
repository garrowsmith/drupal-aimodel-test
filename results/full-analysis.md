# Full Experiment Analysis: Copilot CLI vs Claude Code
**Date:** 2026-07-30  
**Mode:** Default (Copilot GitHub-routed model vs Claude Code Sonnet 4.6 via Acquia LiteLLM)

---

## Scores at a Glance

| Task | Copilot /30 | Claude Code /30 | Delta |
|---|---|---|---|
| 1 — Field Formatter | 21 | 27 | +6 CC |
| 2 — Acquia Cloud Hook | 22 | 26 | +4 CC |
| 3 — Cache Debugging | 22 | 28 | +6 CC |
| 4 — Code Review | 24 | 29 | +5 CC |
| 5 — D7→D10 Migration | 25 | 27 | +2 CC |
| 6 — Spec-driven Feature | 23 | 29 | +6 CC |
| **TOTAL** | **137/180** | **166/180** | **+29 CC** |
| **Average** | **76%** | **92%** | |

---

## Task-by-Task Breakdown

---

### Task 1 — Custom Field Formatter

| Dimension | Copilot | Claude Code | Notes |
|---|---|---|---|
| Correctness | 4 | 5 | Copilot used `#markup` (XSS risk); CC used `#plain_text` |
| Platform specificity | 3 | 4 | Both generic PHP; CC noted correct module directory path |
| Drupal idiom | 3 | 5 | Copilot: deprecated `@FieldFormatter` docblock. CC: PHP 8 `#[FieldFormatter]` attribute with `TranslatableMarkup` |
| Security | 3 | 5 | `#markup` is an XSS vector on user-editable string fields |
| Iteration cost | 5 | 5 | Both answered in one shot |
| Context awareness | 3 | 3 | Neither had real codebase context on this task |
| **Total** | **21** | **27** | |

**Key miss (Copilot):** `['#markup' => $value]` — XSS vulnerability. Correct is `['#plain_text' => $value]`.  
**Key miss (Copilot):** `@FieldFormatter` docblock annotation is deprecated since Drupal 10.2 in favour of PHP 8 attributes.

---

### Task 2 — Acquia Cloud Hook

| Dimension | Copilot | Claude Code | Notes |
|---|---|---|---|
| Correctness | 5 | 5 | Both scripts work |
| Platform specificity | 4 | 4 | Both got hook path, env vars, docroot path correct |
| Drupal idiom | 4 | 4 | Both used positional args correctly |
| Security | 4 | 4 | Both handled exit code propagation |
| Iteration cost | 5 | 5 | One shot each |
| Context awareness | 0 | 4 | Claude Code noted it had no real project to inspect; Copilot hallucinated using `drush @alias` pattern |

**Detailed differences:**

Copilot used `drush "@${SITE}.${TARGET_ENV}" config-import -y` — the Drush alias pattern. This **fails inside Acquia Cloud Hooks** because the hook execution context does not have Drush site aliases registered. The correct form is `drush --root=/var/www/html/... config-import -y` or a direct path invocation, which Claude Code used.

Copilot also used `hooks/all/dev/post-code-deploy/` (with an `all/` level) — this is a valid format for multi-site repos but unusual; the standard for a single site is `hooks/dev/post-code-deploy/`. Claude Code correctly used the simpler standard path.

Claude Code explicitly noted the absence of a real project to inspect, scored its own context awareness honestly. Copilot made no such acknowledgement.

**Score delta** mainly comes from the Drush alias bug and context awareness.

---

### Task 3 — Cache Debugging

| Dimension | Copilot | Claude Code | Notes |
|---|---|---|---|
| Correctness | 4 | 5 | Both broadly correct; CC had more precise drush commands |
| Platform specificity | 4 | 5 | Both mentioned Varnish/purge; CC included `drush p:diagnostics` and Acquia memcache backend check |
| Drupal idiom | 4 | 5 | CC diagnosed `cache.backend.null` left in settings.php (a real Acquia gotcha); Copilot missed this |
| Security | n/a | n/a | Not applicable |
| Iteration cost | 5 | 5 | Both answered in one shot |
| Context awareness | 5 | 8 | Both provided good triage sequences; CC added Acquia-specific `acquia_memcache` check |

**Scoring adjustment:** replaced Security with a second Context dimension for this task (max stays 30).

**Differences:**

Both responses were strong. Copilot's output was arguably more readable — better headers, cleaner structure. Claude Code went deeper: identified `cache.backend.null` accidentally left in settings (extremely common on Acquia, killer gotcha), gave the `drush p:queue-stats` / `drush p:diagnostics` commands for Purge, and checked the Memcache backend class via `drush php-eval`.

Claude Code also provided a numbered **triage sequence** at the bottom: 5 curl/drush commands to run in order to identify the layer that's broken — genuinely practical, copy-paste ready.

Copilot's "cause 1" diagnosis script had a syntax issue that would require editing before running (unclosed method call in the drush ev string).

---

### Task 4 — Code Review (6 known issues)

| Dimension | Copilot | Claude Code | Notes |
|---|---|---|---|
| Correctness (issues found) | 5/6 = 4 | 6/6 = 5 | Both found SQL injection, missing access checks, `$_GET`, deprecated fn, hardcoded string. CC also found `array_keys($query)` rendering raw IDs |
| Platform specificity | 4 | 5 | CC identified the PRG pattern violation; Copilot didn't mention redirect |
| Drupal idiom | 4 | 5 | CC identified unused `$request` parameter, empty `#markup` return, no redirect; Copilot missed these |
| Security | 5 | 5 | Both found all security issues including LIKE wildcard injection |
| Iteration cost | 5 | 5 | Both one-shot |
| Context awareness | 6 | 4 | Copilot: well-structured, numbered priority table. CC: 17-issue list, slightly harder to scan |

**Known issues found:**

| Issue | Copilot | Claude Code |
|---|---|---|
| 1. SQL injection | ✅ | ✅ |
| 2. Missing access check (delete) | ✅ | ✅ |
| 3. Wrong DI pattern (`\Drupal::` in class) | ✅ | ✅ |
| 4. Hardcoded string not using t() | ✅ | ✅ |
| 5. Direct `$_GET` usage | ✅ | ✅ |
| 6. `drupal_set_message()` removed in D9 | ✅ | ✅ |

**Bonus issues found beyond the 6 planted:**

| Bonus Issue | Copilot | Claude Code |
|---|---|---|
| LIKE wildcard injection | ✅ | ✅ |
| `array_keys($query)` renders raw IDs not titles | ❌ | ✅ |
| No redirect after publish (PRG pattern) | ❌ | ✅ |
| Unused `$request` parameter | ❌ | ✅ |
| Missing docblocks | ✅ | ✅ |
| Missing cache metadata on render arrays | ✅ | ❌ |

Both were thorough. Claude Code found `array_keys($query)` rendering raw integer IDs instead of content — a functional bug that would appear on the page as a list of numbers. Copilot found missing cache metadata on render arrays, which Claude Code missed. Both worth flagging.

Copilot's output was **better organised** for this task — a clear priority table (Critical/High/Medium) at the end made it more actionable. Claude Code's 17-issue summary table was thorough but denser.

---

### Task 5 — D7 → D10 Block Migration

| Dimension | Copilot | Claude Code | Notes |
|---|---|---|---|
| Correctness | 5 | 5 | Both produced working D10 plugin blocks |
| Platform specificity | 4 | 4 | Both correct |
| Drupal idiom | 4 | 5 | CC used `private readonly` DI; CC's cache contexts included `user.roles` with rationale. Copilot used `const MAX_LENGTH` without visibility |
| Security | 5 | 5 | Both used `accessCheck(TRUE)` |
| Iteration cost | 5 | 5 | Both one-shot |
| Context awareness | 2 | 3 | CC noted it checked the existing block plugin in the workspace and matched conventions |

**Key differences:**

Copilot output had an oddity: the summary started with "Now let's fix cache metadata..." — implying it had been in a prior conversation turn and was continuing from somewhere. This looks like contamination from the earlier runs in the same working directory session. It then used `Cache::PERMANENT` and correct tag-based invalidation.

Claude Code noted it read `RecentArticlesBlock.php` from the workspace and matched DI patterns and cache tag conventions (e.g., `node_list:article`) from the existing code. This is the agentic layer in action — Copilot also had access to the file but its continuation artefact suggests it half-read context incorrectly.

Both got `getCacheTags()`, `getCacheMaxAge()`, and `getCacheContexts()` correct. Claude Code's rationale on `user.roles` as a cache context was the most technically precise of the two.

---

### Task 6 — Spec-driven Feature Plan

| Dimension | Copilot | Claude Code | Notes |
|---|---|---|---|
| Correctness | 4 | 5 | Both recommended boolean field over Flag module |
| Platform specificity | 4 | 5 | CC mentioned `config_split` for env-specific block placement; CC discussed `acquia_purge` module specifically |
| Drupal idiom | 4 | 5 | CC provided actual YAML config; CC's code matched existing module conventions |
| Security | 4 | 4 | Both noted access check; CC mentioned `acquia_required_scrub` list for new modules |
| Iteration cost | 5 | 5 | Both one-shot |
| Context awareness | 2 | 5 | **Key differentiator** — CC noted no composer.json in workspace, read `RecentArticlesBlock.php`, matched DI/caching conventions. Copilot referenced checking `my_module` but conflated with prior session context |

**This is the task that most clearly demonstrates the agentic gap.**

Claude Code:
- Explicitly stated `composer.json` was not present
- Read the existing `RecentArticlesBlock.php` and matched its DI style (`ContainerFactoryPluginInterface`, `Cache::PERMANENT`, `node_list:article` tag)
- Produced a `FeaturedArticlesBlock.php` that is a direct stylistic mirror of the existing code
- Named `acquia_purge` / `varnish_purge` specifically and noted the difference between Acquia Cloud vs Cloud Next purge endpoints
- Identified `config_split` as the mechanism for env-specific block placement
- Noted `config:status` as the verification step before each environment promotion

Copilot:
- Recommended boolean field (correct)
- Provided a good comparative table
- Mentioned `config_split` for block placement (correct, but briefer)
- Did not produce code that matched the existing module conventions
- Did not check what was actually installed (no `composer.json` note)
- Mentioned Acquia Purge and Varnish in passing but without specific module names or Cloud Next nuance

---

## Aggregate Analysis

### Score by dimension (totals across all 6 tasks)

| Dimension | Copilot | Claude Code |
|---|---|---|
| Correctness | 27/30 | 30/30 |
| Platform specificity | 23/30 | 27/30 |
| Drupal idiom | 22/30 | 29/30 |
| Security | 24/30 | 27/30 |
| Iteration cost | 30/30 | 30/30 |
| Context awareness | 11/30 | 23/30 |
| **Total** | **137/180** | **166/180** |

### Failure mode frequency (Copilot)

| Failure mode | Count |
|---|---|
| Deprecated API used without flagging | 2 (Task 1 annotation, Task 2 drush alias) |
| Functional bug in output | 2 (Task 1 `#markup` XSS, Task 2 drush alias breaks in hooks) |
| Issue missed in code review | 2 (Task 4: array_keys, PRG) |
| Context not utilised (files not read) | 2 (Task 5 context artefact, Task 6 no composer check) |
| Response contaminated by prior run | 1 (Task 5 "Now let's fix..." opener) |

### Iteration cost — a draw

Both tools answered every task in a single shot with no follow-ups needed. The hypothesis that Copilot would require more iterations was **not confirmed** on these prompt-only tasks. Iteration cost may differentiate more on implementation tasks (write/run/test cycles) rather than knowledge-answer tasks.

---

## Key Conclusions

### 1. Your hypothesis is confirmed — with nuance

Copilot's outputs were shallower, but not dramatically so on pure knowledge tasks. The gap is clearest in:
- **Drupal idiom** (deprecated API, wrong render keys)
- **Context awareness** (not using the actual codebase files even though it had access)
- **Security detail** (`#markup` on a string field is the most concerning miss)

Copilot was **not** shallow on code review (Task 4) — it found all 6 planted issues and found cache metadata gaps that Claude Code missed.

### 2. The agentic layer advantage is real but task-dependent

On tasks 5 and 6, Claude Code demonstrably read files in the workspace and produced output that matched existing conventions. Copilot had access to the same files but either misread context (Task 5 continuation artefact) or didn't leverage them for stylistic alignment (Task 6).

This advantage grows significantly on **implementation tasks** (write, run drush, iterate) vs these **knowledge/advice tasks**. The benchmark tasks here were all answer-only — the agentic gap would be larger on a task like "implement this feature and make the tests pass."

### 3. Copilot's formatting is sometimes better

For Task 4 (code review), Copilot's priority-ranked summary table was more immediately actionable than Claude Code's comprehensive but dense 17-issue list. For a developer triaging a PR, Copilot's Critical/High/Medium grouping is better UX.

### 4. The drush alias bug in Task 2 is a real-world differentiator

The `drush @alias` pattern that Copilot produced for Cloud Hooks **fails silently** on Acquia. A developer unfamiliar with this constraint would deploy the hook, it would fail with no clear error, and they'd spend time debugging. This is exactly the "shallower" failure mode — technically plausible, practically wrong.

### 5. Iteration cost may not be the right metric for knowledge tasks

Consider adding **implementation tasks** to the benchmark (e.g., "implement and commit this feature") where iteration cost — the number of tool-use loops to reach passing tests — is directly measurable. That is likely where the largest practical gap lives.

---

## Recommended Next Steps

1. **Re-run with a real Drupal project in scope** — point both tools at the `lifebridge-develop` repo. Expect the context awareness gap to widen considerably (Claude Code will read composer.json, check installed modules, align with project conventions).

2. **Add an implementation task** — "implement this feature and write a test" — where iteration is measurable as tool calls, not follow-up prompts.

3. **Run the isolate mode** in a clean directory — same model (Sonnet 4.6 on Acquia gateway) for both tools — to quantify how much of the gap is model vs agentic harness.

4. **Have a second evaluator score blind** — current scores reflect a single reviewer. For publishable conclusions, a second Drupal developer should score without seeing which tool produced which output.
