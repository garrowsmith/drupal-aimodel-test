Permission is needed for the new `hooks/` directory. Once you approve, the file will be created. Here is the complete content for your review in the meantime:

---

**Exact file path (relative to your repo root):**
```
hooks/dev/post-code-deploy/config-import.sh
```

**Complete script:**

```bash
#!/bin/bash
#
# Acquia Cloud Hook: post-code-deploy
# Runs "drush config-import" after a code deployment to the dev environment.
#
# Arguments provided by Acquia Cloud:
#   $1 - site name (AH_SITE_NAME)
#   $2 - target environment (e.g. dev, stage, prod)
#   $3 - source branch or tag deployed
#   $4 - source branch or tag previously deployed
#   $5 - deploying user name
#   $6 - deploying user email

SITE="$1"
TARGET_ENV="$2"
LOG_FILE="/var/log/sites/${SITE}.${TARGET_ENV}/logs/$(hostname -s)/drush-config-import.log"

echo "[$(date '+%Y-%m-%d %H:%M:%S')] Starting config-import on ${SITE}.${TARGET_ENV}" >> "$LOG_FILE"

cd /var/www/html/${SITE}.${TARGET_ENV}/docroot || {
  echo "[$(date '+%Y-%m-%d %H:%M:%S')] ERROR: Could not cd to docroot" >> "$LOG_FILE"
  exit 1
}

drush --root=/var/www/html/${SITE}.${TARGET_ENV}/docroot \
      --uri=default \
      config-import -y 2>> "$LOG_FILE"

EXIT_CODE=$?

if [ $EXIT_CODE -ne 0 ]; then
  echo "[$(date '+%Y-%m-%d %H:%M:%S')] ERROR: config-import failed with exit code ${EXIT_CODE}" >> "$LOG_FILE"
  exit $EXIT_CODE
fi

echo "[$(date '+%Y-%m-%d %H:%M:%S')] SUCCESS: config-import completed on ${SITE}.${TARGET_ENV}" >> "$LOG_FILE"
exit 0
```

**After saving the file, make it executable:**
```bash
chmod +x hooks/dev/post-code-deploy/config-import.sh
```

---

**Key design decisions:**

| Requirement | Implementation |
|---|---|
| Correct hook directory | `hooks/dev/post-code-deploy/` — Acquia Cloud scans `hooks/<env>/<hook-type>/` |
| Site name variable | `$1` (Acquia passes it as the first positional arg; also available as `$AH_SITE_NAME`) |
| Target environment | `$2` (second positional arg) |
| Log file location | `/var/log/sites/${SITE}.${TARGET_ENV}/logs/$(hostname -s)/drush-config-import.log` — the standard Acquia per-environment log path |
| Fail the deployment | Captures drush's exit code with `$?` and re-exits with it if non-zero |
| Docroot path | `/var/www/html/${SITE}.${TARGET_ENV}/docroot` — the standard Acquia Cloud filesystem layout |

---
Tool: Claude Code (Acquia LiteLLM)
Mode: default
Task: 2
Duration: 88s
Timestamp: 2026-07-30T20:26:01Z
