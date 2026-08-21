Path save: `hooks/dev/post-code-deploy/config-import.sh`

Acquia hook dirs env-specific — `dev` folder run only dev env. Hook type `post-code-deploy` fire after code deploy, before DB update usually — fine for config-import.

```bash
#!/bin/bash
# hooks/dev/post-code-deploy/config-import.sh
# Args from Acquia Cloud: $1=site $2=target_env $3=source_branch $4=deployed_tag/branch $5=repo_url $6=repo_type
set -eu

SITE="${AH_SITE_NAME}"
TARGET_ENV="${AH_SITE_ENVIRONMENT}"

LOG_DIR="/mnt/gfs/${SITE}.${TARGET_ENV}/logs"
LOG_FILE="${LOG_DIR}/config-import.log"
mkdir -p "$LOG_DIR"

TIMESTAMP=$(date '+%Y-%m-%d %H:%M:%S')
DRUSH_ALIAS="@${SITE}.${TARGET_ENV}"

echo "[$TIMESTAMP] Starting config-import on $DRUSH_ALIAS" >> "$LOG_FILE"

if drush "$DRUSH_ALIAS" config-import -y >> "$LOG_FILE" 2>&1; then
  echo "[$TIMESTAMP] config-import SUCCESS on $DRUSH_ALIAS" >> "$LOG_FILE"
  exit 0
else
  EXIT_CODE=$?
  echo "[$TIMESTAMP] config-import FAILED on $DRUSH_ALIAS (exit code $EXIT_CODE)" >> "$LOG_FILE"
  exit "$EXIT_CODE"
fi
```

Notes:
- `AH_SITE_NAME` / `AH_SITE_ENVIRONMENT` — Acquia-provided env vars, site name + target env.
- Path `hooks/dev/post-code-deploy/` scope hook dev only. Other env need own copy or symlink under respective env folder (e.g. `hooks/prod/post-code-deploy/`).
- chmod +x required on file, commit as executable (`git update-index --chmod=+x` if permission lost on push).
- Non-zero exit on `drush` fail bubble up, Acquia mark deploy failed.

---
Tool: Claude Code (Sonnet 5)
Task: 2
Model: anthropic.claude-sonnet-5
