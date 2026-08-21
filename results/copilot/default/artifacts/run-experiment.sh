#!/usr/bin/env bash
# run-experiment.sh
# Runs all benchmark task prompts against both Copilot CLI and Claude Code,
# capturing raw outputs to results/ for blind scoring.
#
# Usage:
#   ./run-experiment.sh                         # run all tasks, both tools, default models
#   ./run-experiment.sh --tool copilot --task 1
#   ./run-experiment.sh --tool claude-code --task 3
#   ./run-experiment.sh --copilot-model gpt-5.4 # override Copilot model
#
# Experiment modes (set via --mode):
#   default   Copilot default model (GPT-4o/Sonnet 4.5) vs Claude Code Sonnet 4.6
#             Tests real-world out-of-box experience. Model AND tooling differ.
#
#   isolate   Both tools use Sonnet 4.6 via Acquia LiteLLM gateway (BYOK).
#             Tests agentic layer only — same model, same gateway, different harness.
#             Requires Acquia gateway credentials (read from ~/.claude/settings.json).
#
# Prerequisites:
#   - gh copilot CLI installed and authenticated
#   - Claude Code CLI installed: which claude
#   - For --mode isolate: ANTHROPIC_BASE_URL and ANTHROPIC_AUTH_TOKEN in env or
#     ~/.claude/settings.json

set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
TASKS_DIR="$SCRIPT_DIR/tasks/prompts"
RESULTS_DIR="$SCRIPT_DIR/results"
TOOL="both"
TASK="all"
MODE="default"
COPILOT_MODEL_OVERRIDE=""

# Parse args
while [[ $# -gt 0 ]]; do
  case $1 in
    --tool) TOOL="$2"; shift 2 ;;
    --task) TASK="$2"; shift 2 ;;
    --mode) MODE="$2"; shift 2 ;;
    --copilot-model) COPILOT_MODEL_OVERRIDE="$2"; shift 2 ;;
    *) echo "Unknown arg: $1"; exit 1 ;;
  esac
done

# In isolate mode, read Acquia gateway credentials from Claude Code settings
# and configure Copilot CLI to use the same endpoint and model.
setup_isolate_mode() {
  local settings_file="$HOME/.claude/settings.json"
  if [[ ! -f "$settings_file" ]]; then
    echo "ERROR: ~/.claude/settings.json not found. Cannot set up isolate mode."
    exit 1
  fi

  ACQUIA_BASE_URL=$(python3 -c "import json; d=json.load(open('$settings_file')); print(d['env']['ANTHROPIC_BASE_URL'])" 2>/dev/null || true)
  ACQUIA_AUTH_TOKEN=$(python3 -c "import json; d=json.load(open('$settings_file')); print(d['env']['ANTHROPIC_AUTH_TOKEN'])" 2>/dev/null || true)
  ACQUIA_SONNET_MODEL=$(python3 -c "import json; d=json.load(open('$settings_file')); print(d['env']['ANTHROPIC_DEFAULT_SONNET_MODEL'])" 2>/dev/null || echo "anthropic.claude-sonnet-4-6")

  if [[ -z "$ACQUIA_BASE_URL" || -z "$ACQUIA_AUTH_TOKEN" ]]; then
    echo "ERROR: Could not read ANTHROPIC_BASE_URL or ANTHROPIC_AUTH_TOKEN from settings."
    exit 1
  fi

  # Export for Copilot CLI BYOK (Anthropic provider type)
  export COPILOT_PROVIDER_TYPE="anthropic"
  export COPILOT_PROVIDER_BASE_URL="$ACQUIA_BASE_URL"
  export COPILOT_PROVIDER_BEARER_TOKEN="$ACQUIA_AUTH_TOKEN"
  export COPILOT_MODEL="$ACQUIA_SONNET_MODEL"

  echo "  [isolate mode] Copilot routing via: $ACQUIA_BASE_URL"
  echo "  [isolate mode] Copilot model: $ACQUIA_SONNET_MODEL"
}

mkdir -p "$RESULTS_DIR/copilot" "$RESULTS_DIR/claude-code"

if [[ "$MODE" == "isolate" ]]; then
  echo "=== Isolate mode: same model + gateway for both tools ==="
  setup_isolate_mode
  RESULT_SUBDIR="isolate"
else
  RESULT_SUBDIR="default"
fi

mkdir -p "$RESULTS_DIR/copilot/$RESULT_SUBDIR" "$RESULTS_DIR/claude-code/$RESULT_SUBDIR"

run_task_copilot() {
  local task_num="$1"
  local prompt_file="$TASKS_DIR/task-$(printf '%02d' "$task_num")-prompt.txt"
  local output_file="$RESULTS_DIR/copilot/$RESULT_SUBDIR/task-$(printf '%02d' "$task_num").md"

  if [[ ! -f "$prompt_file" ]]; then
    echo "  [SKIP] Prompt file not found: $prompt_file"
    return
  fi

  echo "  Running Task $task_num via Copilot CLI (mode: $MODE)..."
  local start_time end_time
  start_time=$(date +%s)

  local model_flag=""
  if [[ -n "$COPILOT_MODEL_OVERRIDE" ]]; then
    model_flag="--model $COPILOT_MODEL_OVERRIDE"
  fi

  # --yolo: allow all tools (file read, shell, web) — gives Copilot full agentic access
  # -C: set working directory to project root so it has codebase context
  # -s: silent mode (response only, no stats noise)
  # --output-format text: plain text output
  # shellcheck disable=SC2086
  gh copilot \
    -p "$(cat "$prompt_file")" \
    -C "$SCRIPT_DIR" \
    --yolo \
    --no-custom-instructions \
    -s \
    $model_flag \
    2>&1 | tee "$output_file"

  end_time=$(date +%s)
  {
    echo ""
    echo "---"
    echo "Tool: Copilot CLI"
    echo "Mode: $MODE"
    [[ -n "$COPILOT_MODEL_OVERRIDE" ]] && echo "Model override: $COPILOT_MODEL_OVERRIDE"
    [[ "$MODE" == "isolate" ]] && echo "Model: $COPILOT_MODEL (Acquia LiteLLM)"
    echo "Task: $task_num"
    echo "Duration: $((end_time - start_time))s"
    echo "Timestamp: $(date -u +%Y-%m-%dT%H:%M:%SZ)"
  } >> "$output_file"

  echo "  Done ($((end_time - start_time))s). Output: $output_file"
}

run_task_claude() {
  local task_num="$1"
  local prompt_file="$TASKS_DIR/task-$(printf '%02d' "$task_num")-prompt.txt"
  local output_file="$RESULTS_DIR/claude-code/$RESULT_SUBDIR/task-$(printf '%02d' "$task_num").md"

  if [[ ! -f "$prompt_file" ]]; then
    echo "  [SKIP] Prompt file not found: $prompt_file"
    return
  fi

  echo "  Running Task $task_num via Claude Code (mode: $MODE)..."
  local start_time end_time
  start_time=$(date +%s)

  # Run from the experiment directory so Claude Code has codebase context
  (cd "$SCRIPT_DIR" && claude \
    -p "$(cat "$prompt_file")" \
    --output-format text) \
    2>&1 | tee "$output_file"

  end_time=$(date +%s)
  {
    echo ""
    echo "---"
    echo "Tool: Claude Code (Acquia LiteLLM)"
    echo "Mode: $MODE"
    echo "Task: $task_num"
    echo "Duration: $((end_time - start_time))s"
    echo "Timestamp: $(date -u +%Y-%m-%dT%H:%M:%SZ)"
  } >> "$output_file"

  echo "  Done ($((end_time - start_time))s). Output: $output_file"
}

TASKS=(1 2 3 4 5 6)
if [[ "$TASK" != "all" ]]; then
  TASKS=("$TASK")
fi

echo "=== Experiment Runner ==="
echo "Tool: $TOOL | Tasks: ${TASKS[*]} | Mode: $MODE"
echo ""

for t in "${TASKS[@]}"; do
  echo "--- Task $t ---"
  if [[ "$TOOL" == "both" || "$TOOL" == "copilot" ]]; then
    run_task_copilot "$t"
  fi
  if [[ "$TOOL" == "both" || "$TOOL" == "claude-code" ]]; then
    run_task_claude "$t"
  fi
  echo ""
done

echo "=== Run complete ==="
echo "Results in: $RESULTS_DIR/$RESULT_SUBDIR/"
echo ""
echo "Next steps:"
echo "  1. Rename outputs to output-NN-A.md / output-NN-B.md before sharing with evaluators"
echo "  2. Score using scoring/scorecard-template.md"
echo "  3. If this was --mode default, consider a follow-up run with --mode isolate"
echo "     to separate model capability from agentic harness differences"
