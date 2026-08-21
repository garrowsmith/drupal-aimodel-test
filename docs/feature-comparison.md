# Feature Comparison: GitHub Copilot vs Claude Code (Acquia LiteLLM)

## Overview

This comparison covers four modes. The Copilot CLI (`gh copilot`) is a full agentic harness — not just chat. It supports `--yolo` for autonomous tool use, BYOK to point at any Anthropic/OpenAI endpoint, and is fully scriptable. This makes two distinct experiment designs possible:

**Mode A (default):** Each tool uses its out-of-box model. Tests real-world experience.  
**Mode B (isolate):** Both tools point at Acquia LiteLLM Sonnet 4.6 via BYOK. Tests the agentic harness only — model and gateway are controlled variables.

| Dimension | Copilot Chat (VS Code) | Copilot Agent (VS Code) | Copilot CLI (`gh copilot`) | Claude Code + drupal-dev-kit |
|---|---|---|---|---|
| **Interface** | IDE chat panel | IDE agent panel | Terminal CLI | Terminal CLI |
| **Agentic** | No | Yes (limited) | Yes (full) | Yes (full) |
| **Scriptable** | No | No | **Yes** | Yes |
| **Default model** | GPT-4o / Sonnet 4.5 | Same | GPT-4o / Sonnet 4.5 | Sonnet 4.6 (Acquia) |
| **BYOK / custom gateway** | No | No | **Yes** (Anthropic type supported) | Yes (Acquia LiteLLM) |
| **Can use same model as Claude Code** | No | No | **Yes** (`--mode isolate`) | Yes |
| **Custom instructions** | `.github/copilot-instructions.md` | Same | `AGENTS.md` / `--no-custom-instructions` | `CLAUDE.md` |
| **Plugin / agent ecosystem** | GitHub MCP | GitHub MCP | GitHub MCP + custom MCPs | drupal-dev-kit agents |
| **Reasoning effort control** | No | No | `--effort` flag | `effortLevel` setting |

---

## Capabilities Deep Dive

### 1. Codebase Context

| Feature | Copilot Chat | Copilot Agent | Claude Code |
|---|---|---|---|
| Open file context | Yes | Yes | Yes |
| Whole repo search | Yes (via @github) | Yes | Yes |
| Reads files it hasn't been shown | No (must open in editor) | Yes (can open files) | Yes |
| Awareness of uncommitted changes | Only open files | Yes | Yes |
| Can read `composer.json` to check installed modules | Manual (must open file) | Yes | Yes |
| Understands project structure without guidance | Partial | Partial | Yes |

### 2. Tool Use / Actions

| Feature | Copilot Chat | Copilot Agent | Claude Code |
|---|---|---|---|
| Runs terminal commands | No | Yes (approval required) | Yes |
| Edits files directly | No (suggests code) | Yes | Yes |
| Runs tests | No | Yes (generic) | Yes (drupal-code-reviewer, test-runner agents) |
| Runs drush commands | No | Yes (generic shell) | Yes (native, with Drupal context) |
| Reads Acquia environment state | No | No | Yes (acquia-env-manager agent) |
| Interacts with Jira | No | No | Yes (jira-reader agent) |
| Commits / branches / PRs | No | Limited | Yes (git-manager agent) |
| Uses .github/copilot-instructions.md | Yes | Yes | N/A (uses CLAUDE.md) |

### 3. Drupal/Acquia Specialisation

| Feature | Copilot Chat | Copilot Agent | Claude Code |
|---|---|---|---|
| Drupal coding standards awareness | General (training data) | General | Explicit (drupal-code-reviewer agent) |
| Knows Acquia Cloud Hook patterns | Training data only | Training data only | Training data + acquia-env-manager |
| Can check existing config splits | No | Partially (reads files) | Yes |
| BLT awareness | Training data | Training data | Training data |
| Checks for deprecated APIs (D7→D10) | Partial | Partial | Yes (drupal-code-reviewer) |
| Security review (access checks, sanitization) | Ad hoc | Ad hoc | Structured (code reviewer agent with rubric) |
| OpenSpec / spec-driven workflow | No | No | Yes (spec-writer, implement-spec skills) |

### 4. Multi-Step Planning

| Feature | Copilot Chat | Copilot Agent | Claude Code |
|---|---|---|---|
| Can produce implementation plan | Yes | Yes | Yes |
| Can execute the plan autonomously | No | Partially | Yes |
| Plan grounded in actual codebase | Partial | Yes | Yes |
| Iterates until tests pass | No | Partially | Yes |
| Specialised agents per subtask | No | No | Yes (reviewer, implementer, tester are separate agents) |

### 5. Automation & Integration

| Feature | Copilot Chat | Copilot Agent | Claude Code |
|---|---|---|---|
| Scriptable (batch/CI use) | No | No | Yes (CLI, JSON output) |
| Equivalent CLI | `gh copilot -p` (limited) | None | `claude -p` |
| Hooks on file save / git events | No (manual only) | No | Yes (Claude Code hooks) |
| Recurring scheduled tasks | No | No | Yes (CronCreate) |
| Can be used in CI pipeline | No | No | Yes |

---

## Pros and Cons

### GitHub Copilot Chat

**Pros**
- Zero context-switching — stays in VS Code where you're already working
- Fast for single-file completions and quick Q&A
- `.github/copilot-instructions.md` provides lightweight persistent context
- Familiar to developers already using VS Code
- No CLI or terminal required — accessible to less technical team members
- Good for autocomplete-style suggestions mid-edit

**Cons**
- No tool use — can't run drush, read environment state, or check Acquia config
- Context is limited to open files unless you explicitly add with `@workspace`
- No structured specialisation — same model handles code review, planning, migration, all generically
- Not scriptable — impossible to run 6 benchmark tasks automatically
- Outputs are suggestions only — developer must copy/paste and apply
- No audit trail of reasoning or tool calls
- Iteration loop is entirely manual

### GitHub Copilot Agent Mode (VS Code)

**Pros**
- Can run terminal commands (drush, git, composer) with approval
- Can create and edit files directly
- Better codebase grounding than Chat mode
- Same IDE-native experience

**Cons**
- Still requires VS Code — not scriptable or CI-friendly
- No Drupal/Acquia specialisation in tooling — generic shell access only
- Each tool call requires user approval by default
- No specialised agents — same model plans and executes everything
- Limited MCP tool ecosystem compared to Claude Code
- `.github/copilot-instructions.md` context is relatively thin

### Claude Code via Acquia LiteLLM

**Pros**
- Fully agentic and scriptable — runnable in CI, batch scripts, scheduled tasks
- Specialised agents for distinct tasks (reviewer, implementer, tester, jira, acquia)
- Acquia-aware through acquia-env-manager: can pull DB, sync env, check state
- drupal-dev-kit provides Drupal-specific code review with an explicit rubric
- OpenSpec workflow enables spec → design → implementation → review pipeline
- Full tool access: drush, composer, git, Acquia CLI, Jira, web search
- Reasoning is visible — can explain why a decision was made
- CLAUDE.md and memory system provide persistent project context
- Runs in terminal — no IDE dependency, works in headless environments

**Cons**
- Terminal-only — requires comfort with CLI
- Higher cognitive overhead for simple tasks (overkill for a quick fix)
- Context window cost — more complex tasks consume more tokens (relevant on metered gateway)
- Onboarding curve for new team members unfamiliar with the agent model
- drupal-dev-kit agents are Acquia PSO-specific — not available to all Drupal developers
- Requires Acquia LiteLLM gateway access (internal Acquia tooling)

---

## The "Depth" Spectrum

The core of your hypothesis maps onto this spectrum:

```
Shallow ←————————————————————————→ Deep

Copilot Chat     Copilot Agent     Claude Code
   │                  │                 │
Single-turn       Multi-step        Multi-agent
 suggestion        execution          pipeline
   │                  │                 │
Open files       Codebase aware    Environment-aware
   │                  │                 │
Generic PHP       Generic tools    Drupal/Acquia tools
   │                  │                 │
No audit          Basic trail      Full reasoning trail
```

"Shallowness" in practice means:
- Correct-looking code that uses the wrong Drupal API (plugin vs hook, wrong annotation key)
- Missing Acquia platform details (wrong Cloud Hook path, missing env variable usage)
- No awareness of what's already in `composer.json` — recommends installing a module already present
- No security review unless explicitly asked — and then only generically
- No iteration toward a passing test or passing code review

---

## Automation Options for Running This Experiment

### Option A: `gh copilot` CLI — default model (recommended starting point)

Both tools run fully automated. Copilot uses its default GitHub-routed model (GPT-4o or Sonnet 4.5 depending on your plan); Claude Code uses Sonnet 4.6 via Acquia LiteLLM.

```bash
./run-experiment.sh                    # all 6 tasks, both tools
./run-experiment.sh --tool copilot --task 2   # single task
```

This tests real-world out-of-box experience. Model capability and agentic harness both differ.

### Option B: `gh copilot` CLI — isolate mode (cleanest scientific comparison)

Both tools use Sonnet 4.6 via Acquia LiteLLM gateway (BYOK). Only the agentic harness differs.
Copilot CLI supports `COPILOT_PROVIDER_TYPE=anthropic` pointing at `gateway-internal.ai.acquia.io`.

```bash
./run-experiment.sh --mode isolate     # reads Acquia credentials from ~/.claude/settings.json
```

This is the experiment that directly tests your hypothesis: same model, different harness.

### Option C: Manual execution in VS Code (qualitative supplement)

Run each task manually in Copilot Chat and Copilot Agent Mode, save output.
Useful to verify whether VS Code Agent Mode (with file/shell access inside the IDE) behaves
differently from the CLI — it may, since VS Code provides richer LSP context.

### Recommendation

Run **Option A** first (fast, real-world). If results are ambiguous, run **Option B** to
control for model differences. Option C as a qualitative sanity check if needed.
