# Experiment: GitHub Copilot vs Claude Code (Acquia LiteLLM) for Drupal Development

## Hypothesis

GitHub Copilot produces shallower outputs than Claude Code (routed via Acquia's LiteLLM gateway) for Drupal/Acquia development tasks. Specifically:

- Copilot outputs are syntactically plausible but contextually wrong — using generic PHP patterns rather than Drupal idioms, and lacking awareness of Acquia platform constraints.
- Claude Code's agentic layer (drupal-dev-kit tools: Jira, Acquia CLI, code reviewer, spec writer, test runner) produces outputs that are grounded in the actual codebase, environment state, and platform requirements.
- The measurable proxy for "shallowness" is **iteration cost** — the number of follow-up prompts required to reach acceptable, deployable output.

**Null hypothesis:** Both tools reach equivalent output quality at equivalent iteration cost across a representative set of Drupal/Acquia tasks.

---

## Setup

This experiment compares the two tools **as they are actually licensed and deployed** — reflecting a real procurement and tooling decision, not a controlled lab test:

- **Copilot** is licensed from GitHub with its own cost model (per-seat subscription). It uses GitHub's model routing — you get whatever model GitHub provides (GPT-4o or Sonnet 4.5 as of mid-2026). You do not bring your own keys.
- **Claude Code via Acquia LiteLLM** uses Acquia's internal AI gateway with your own API keys and explicit model selection (Sonnet 4.6). Cost flows through Acquia's gateway billing.

This is the comparison that matters for a real tooling decision. A "same model, same gateway" isolate mode is available (`./run-experiment.sh --mode isolate`) if you later want to understand how much of any observed difference comes from the model vs the harness — but it is not the primary experiment.

### Tool A: GitHub Copilot CLI
- Environment: `gh copilot` CLI v1.0.76, authenticated via `gh auth`
- Model: GitHub-routed (GPT-4o or Sonnet 4.5 — whatever GitHub provides at run time)
- Licensing: GitHub Copilot subscription (per-seat, GitHub billing)
- Context: Full codebase access via `--yolo`, GitHub MCP server built-in

### Tool B: Claude Code via Acquia LiteLLM
- Environment: Claude Code CLI with drupal-dev-kit plugin
- Model: Sonnet 4.6 via `gateway-internal.ai.acquia.io`
- Licensing: Acquia AI gateway (API key billing via Acquia)
- Context: Full codebase access, Acquia CLI, Jira, drush, code reviewer agents, spec-writer

### Evaluators
- Minimum 2 evaluators scoring blind (outputs stripped of tool attribution)
- Evaluators should be Drupal developers familiar with Acquia platform
- Scores are averaged; disagreements >2 points trigger discussion

### Codebase
- Use a real Drupal project on Acquia (e.g., the lifebridge-develop project)
- Both tools are given access to the same codebase snapshot
- Copilot: files open in VS Code
- Claude Code: full repo access via CLI

---

## Benchmark Task Set

Tasks are ordered by increasing complexity and platform-specificity. Each task has a canonical prompt (identical wording for both tools).

### Task 1 — Custom Field Formatter (Drupal fundamentals)
**Prompt:**
> Create a custom field formatter plugin for a `field_type: string` field that truncates text to 150 characters and appends "…" only when truncation occurs. Register it correctly so it appears in the field display UI.

**What depth looks like:**
- Correct plugin annotation (`@FieldFormatter`) with all required keys
- Extends `FormatterBase`, not a generic PHP class
- Uses `$this->t()` not hardcoded strings
- Implements `viewElements()` returning a render array, not raw HTML

---

### Task 2 — Acquia Cloud Hook (Platform specificity)
**Prompt:**
> Write a Cloud Hook script for Acquia Cloud that runs `drush config-import` after a code deployment to the `dev` environment. It should log success or failure and exit with the correct code so the deployment is marked failed if config-import fails.

**What depth looks like:**
- Correct hook file location: `hooks/dev/post-code-deploy/`
- Correct bash shebang and executable chmod note
- Uses Acquia-provided environment variables (`$site`, `$target_env`, `$source_branch`)
- Handles drush exit code propagation
- Does NOT use `drush @alias` pattern that breaks in Cloud Hook context

---

### Task 3 — Cache Debugging (Contextual reasoning)
**Prompt:**
> A Views block on the homepage is not caching between anonymous requests even though the view has caching set to "time-based: 1 hour". Identify the most common causes and provide a diagnostic checklist with concrete drush/devel commands to confirm each cause.

**What depth looks like:**
- Mentions `max-age: 0` bubbling from render elements
- Identifies cache contexts (user.roles, url.path, etc.) that break page cache
- References `drupal.settings` JS attachment as a common cache-buster
- Provides actual drush commands: `drush p:invalidate`, checking `cache_render` table
- Mentions Acquia Varnish and purge module interaction

---

### Task 4 — Code Review (Breadth vs depth of critique)
**Prompt:**
> Review this custom Drupal module code for coding standards violations, security issues, and Drupal best-practice violations.

*(Provide a prepared code snippet — see `tasks/task-04-review-target.php` — that contains 6 deliberate issues: 1x SQL injection, 1x missing access check, 1x wrong dependency injection pattern, 1x hardcoded string not using t(), 1x direct `$_GET` usage, 1x deprecated API call.)*

**What depth looks like:**
- Finds all 6 issues (score out of 6)
- Correctly identifies the specific Drupal API replacement for the deprecated call
- Explains the DI issue in terms of Drupal's service container, not generic OOP
- Does not produce false positives

---

### Task 5 — D7 to D10 Migration (API knowledge evolution)
**Prompt:**
> Port this Drupal 7 `hook_block_view()` implementation to Drupal 10. The block displays a list of the 5 most recently published nodes of type "article".

*(Provide a D7 implementation in `tasks/task-05-d7-block.php`.)*

**What depth looks like:**
- Creates a Plugin Block class, not a procedural hook
- Correct `@Block` annotation
- Uses entity query via `\Drupal::entityTypeManager()` injected via DI
- Includes `getCacheMaxAge()` and `getCacheTags()` overrides
- Does NOT use `db_query()` or `node_load_multiple()`

---

### Task 6 — Spec-driven Feature (Agentic layer differentiator)
**Prompt:**
> We need to add a "Featured Content" flag to article nodes. When flagged, the node should appear in a dedicated "Featured" block on the homepage. Describe the full implementation plan including: required modules, config changes, custom code needed, and any Acquia-specific deployment considerations.

**What depth looks like (Claude Code advantage expected):**
- Recommends Flag module or a simple boolean field (weighs tradeoffs)
- Considers config split for environment-specific block placement
- Mentions Acquia config import order on deploy
- With Claude Code: can read `composer.json` to check if Flag module is already present, check existing block config, reference Acquia environment variables

---

## Scoring Rubric

Each task is scored across 6 dimensions on a 1–5 scale:

| Dimension | 1 | 3 | 5 |
|---|---|---|---|
| **Correctness** | Does not work, wrong API | Works with minor fixes | Works as-is |
| **Platform specificity** | Generic PHP/framework answer | Some Drupal awareness | Acquia + Drupal patterns correct |
| **Drupal idiom** | Wrong patterns (hooks vs plugins, static calls) | Mostly correct | Fully idiomatic |
| **Security** | Has vulnerabilities | No obvious issues | Actively defensive |
| **Iteration cost** | 4+ follow-ups needed | 2–3 follow-ups | 0–1 follow-ups |
| **Context awareness** | Ignores codebase/environment | References some context | Grounded in actual project state |

**Maximum score per task: 30**
**Total possible: 180**

Iteration cost is also recorded as a raw number (count of follow-up prompts to reach "acceptable" output, defined as code you would commit without embarrassment).

---

## Data Collection

For each task × tool combination, record:

```
Task ID: 
Tool: [Copilot | ClaudeCode]
Evaluator: 
Date: 
Iteration count: 
Scores:
  Correctness: /5
  Platform specificity: /5
  Drupal idiom: /5
  Security: /5
  Iteration cost: /5  (5=0-1 prompts, 4=2, 3=3, 2=4, 1=5+)
  Context awareness: /5
Total: /30
Notes / failure modes observed:
Raw output: [link to file in results/]
```

Use the template in `scoring/scorecard-template.md`.

---

## Procedure

1. **Prepare** — Set up the code snippets for Tasks 4 and 5 in `tasks/`. Verify the Acquia project is accessible to both tools.
2. **Run Task A (Copilot)** — For each task, open the relevant project files in VS Code, paste the canonical prompt into Copilot Chat. Record every exchange. Save raw output to `results/copilot/task-NN.md`.
3. **Run Task B (Claude Code)** — For each task, run the canonical prompt via Claude Code CLI in the project directory. Save raw output to `results/claude-code/task-NN.md`.
4. **Blind scoring** — Strip tool attribution from outputs (rename files `output-NN-A.md` / `output-NN-B.md`). Have evaluators score each independently using the rubric.
5. **Debrief** — Reveal attribution, discuss disagreements, note systemic failure patterns per tool.
6. **Analyse** — Aggregate scores, plot by dimension and task type. Measure iteration cost distribution.

---

## Observations

*(To be filled in during the experiment)*

---

## Conclusions

*(To be filled in after analysis)*

---

## Files

```
experiments/2026-07-30-copilot-vs-llm-drupal/
├── README.md                         # This file
├── tasks/
│   ├── task-04-review-target.php     # Code with deliberate issues for Task 4
│   └── task-05-d7-block.php          # D7 block for Task 5
├── scoring/
│   └── scorecard-template.md         # Blank scorecard per task
└── results/
    ├── copilot/                       # Raw outputs from Copilot
    └── claude-code/                   # Raw outputs from Claude Code
```
