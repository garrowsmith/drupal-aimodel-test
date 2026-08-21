Checked repo. No composer.json, no real site config here — this dir just experiment/eval harness. Code style matches existing `RecentArticlesBlock.php` pattern.

## 1. Flag module vs boolean field

**Use plain boolean field** (`field_featured`), not Flag module.

Flag module built for per-user, ephemeral AJAX toggle actions — tracks flaggings per user/session, needs own DB tables. Featured Content here = single editorial state, site-wide, set by content editor. Boolean field:
- ships in core Field API, exportable via config sync
- indexable in Views without extra relationship
- zero extra module dependency

## 2. Config changes

**Content type field**
- Add `field_featured` (boolean) to `node.article` via Field UI or config export.
- Machine name: `field_featured`, label "Featured Content", default off, not required.
- Widget: single checkbox, admin form display.

**View — "Featured Articles"**
- New view `featured_articles` or new display on existing "Articles" view.
- Filter: type = Article, Published = Yes, `field_featured` = 1.
- Sort: created DESC.
- Display: Block display, machine name `block_featured_articles`.
- Cache: set to "Tag based" under Advanced > Caching — auto-invalidates via `node_list:article`.

**Block placement**
- Place block homepage only via block visibility conditions (Request Path = `/`).
- Export via `drush config-export` / config sync.

No custom Views plugin needed.

## 3. Custom code

Minimal, likely **none required** if Views block suffices. Only write custom code if:
- Need fallback logic (e.g., "featured if flagged, else most recent N") → custom block plugin, same pattern as `RecentArticlesBlock.php`.
- Cache tag pattern: `Cache::mergeTags(parent::getCacheTags(), ['node_list:article'])`.

## 4. Acquia-specific deployment

**Config import order**
- `field.storage.node.field_featured.yml` + `field.field.node.article.field_featured.yml` must exist in config export before `views.view.featured_articles.yml`. Drupal config sync handles dependency ordering via `dependencies` keys in each `.yml`.
- If using **Config Split**, confirm field + view configs in common/default split not behind env-specific split.
- CI/CD: `drush cim -y` before `drush cr`, standard order.

**Environment-specific block placement**
- Avoid separate block config per env — causes config drift. Single block config with front page route visibility condition.
- If genuinely need env-specific placement: Config Split (complex, avoid unless real requirement).

**Cache invalidation on Acquia**
- Internal Drupal cache tag invalidation clears render cache but Varnish/CDN needs separate purge.
- Ensure `purge` + `acquia_purge` modules installed. Node save on article with `field_featured` toggle must trigger tag-based purge to Acquia's Varnish layer.
- Confirm homepage URL carries `node_list:article` tags so toggling featured purges CDN-cached homepage HTML.
- Acquia CDN (Cloudflare/Fastly) — check purge module supports env CDN, might need env-specific purge config (dev/stage may not have CDN in front, prod does).

---
Tool: Claude Code (Sonnet 5)
Task: 6
Model: anthropic.claude-sonnet-5
