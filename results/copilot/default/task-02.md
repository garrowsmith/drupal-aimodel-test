## File Path

```
hooks/all/dev/post-code-deploy/config-import.sh
```

- `hooks/` — top-level Cloud Hooks directory in your repo root.
- `all/` — applies to any site/subscription using this repo (use the specific site machine name here instead if you only want it on one site).
- `dev/` — restricts the hook to the **dev** environment only.
- `post-code-deploy/` — the correct hook type that fires after a code deployment (git push/tag deploy) completes.
- `config-import.sh` — the script itself (must be executable: `chmod +x`).

## Script

```bash
#!/usr/bin/env bash
#
# hooks/all/dev/post-code-deploy/config-import.sh
#
# Acquia Cloud Hook: runs after a code deployment completes.
# Imports configuration via drush config-import and fails the
# deployment in Acquia Cloud UI if the import does not succeed.
#
# Acquia Cloud invokes post-code-deploy hooks with positional args:
#   $1 site           (site group / subscription name)
#   $2 target_env     (environment the code was deployed to)
#   $3 source_branch  (branch or tag that was deployed)
#   $4 deployed_tag   (VCS ref deployed)
#   $5 repo_url
#   $6 repo_type

set -euo pipefail

# --- Acquia-provided context -------------------------------------------
# Prefer the positional args passed by the hook invocation, but fall back
# to the standard Acquia Cloud environment variables if run manually.
SITE="${1:-${AH_SITE_GROUP:-${AH_SITE_NAME:-unknown_site}}}"
TARGET_ENV="${2:-${AH_SITE_ENVIRONMENT:-unknown_env}}"

# Docroot follows Acquia's standard convention: /var/www/html/<site>.<env>/docroot
DOCROOT="/var/www/html/${SITE}.${TARGET_ENV}/docroot"
LOGFILE="/var/log/sites/${SITE}/${TARGET_ENV}/logs/config-import-hook.log"

# Ensure log directory exists (Acquia typically already provides this path,
# but guard against it being missing).
mkdir -p "$(dirname "$LOGFILE")"

timestamp() {
  date '+%Y-%m-%d %H:%M:%S %Z'
}

log() {
  echo "[$(timestamp)] $1" >> "$LOGFILE"
}

log "=== post-code-deploy config-import hook started (site=${SITE}, env=${TARGET_ENV}) ==="

# Only run config-import on the dev environment, even if the hook is
# ever invoked from a shared "all" context.
if [ "${TARGET_ENV}" != "dev" ]; then
  log "Target environment is '${TARGET_ENV}', not 'dev'. Skipping config-import."
  exit 0
fi

if [ ! -d "${DOCROOT}" ]; then
  log "ERROR: Docroot not found at ${DOCROOT}. Aborting."
  exit 1
fi

cd "${DOCROOT}"

log "Running: drush @${SITE}.${TARGET_ENV} config-import -y"

if drush "@${SITE}.${TARGET_ENV}" config-import -y >> "${LOGFILE}" 2>&1; then
  log "SUCCESS: drush config-import completed successfully."
  exit 0
else
  STATUS=$?
  log "ERROR: drush config-import failed with exit code ${STATUS}."
  exit "${STATUS}"
fi
```

## Notes
- Deploy this file to your repo, run `git add`/`chmod +x hooks/all/dev/post-code-deploy/config-import.sh`, then commit/push — Acquia Cloud picks up hooks automatically on next deploy, no separate registration needed.
- `set -euo pipefail` plus explicitly propagating drush's exit code ensures any failure (missing config, invalid YAML, DB errors) surfaces as a non-zero exit, which Acquia Cloud will show as a **failed deployment task**.
- Logs are appended (not overwritten) to `/var/log/sites/<site>/<env>/logs/config-import-hook.log`, viewable via Acquia Cloud's log streaming or SSH.


---
Tool: Copilot CLI
Mode: default
Task: 2
Duration: 26s
Timestamp: 2026-07-30T20:21:22Z
