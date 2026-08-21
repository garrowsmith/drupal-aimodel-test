**Note:** No `composer.json` or Drupal config export exists in this workspace (only `README.md`, `docs/`, `tasks/`, and `my_module/` with one block plugin, `RecentArticlesBlock.php`). This isn't a live Drupal codebase, so recommendations below reflect Drupal 10 + Acquia best practice rather than an inspected project state. I did check `my_module` for existing conventions (PSR-4 block plugin, DI via `ContainerFactoryPluginInterface`, entity query with `accessCheck`, cache tags `node_list:article`) and align the new code with that style.

## 1. Flag module vs. boolean field

**Recommendation: simple boolean field (`field_featured`), not the Flag module.**

| Consideration | Boolean field | Flag module |
|---|---|---|
| Use case fit | Single, editorial, node-owned toggle | Per-user flagging, multiple flag types, "my bookmarks" |
| Dependencies | None (Field API is core) | Adds `flag` + `flag_views` as new deps |
| Editorial UX | Checkbox on node edit form, in Views/Content moderation | Separate flag link/action, less discoverable to editors |
| Views integration | Native field filter/sort | Requires Flag's Views relationship |
| Acquia deploy risk | Config-only, no new contrib module to vet/patch | New module = extra security review, update cadence |

Flag is the right tool when flagging is *user-specific* (e.g., "save for later" per authenticated user) or you need multiple flag types with permissions per role. Here the requirement is a single **editorial** "is this featured" toggle set by content editors — a boolean field is simpler, has zero new dependencies, is trivially config-exportable, and is queryable directly in a View without extra relationships. Go with the field.

## 2. Configuration changes

1. **Field on `article` content type**
   - Machine name: `field_featured`
   - Type: Boolean (`field_ui` route or `drush generate` scaffolding)
   - Widget: "Single on/off checkbox", label "Featured Content"
   - Form display: place in existing article edit form, default off
   - Permissions: ensure only roles that manage editorial content (e.g., `editor`) can edit the field — restrict via field permissions module if granular control is needed, otherwise it inherits `edit any/own article content`.
   - Export: `drush config-export` → produces `field.storage.node.field_featured.yml` and `field.field.node.article.field_featured.yml`.

2. **View: "Featured Articles"**
   - New view `views.view.featured_articles.yml`, machine name `featured_articles`.
   - Base table: Content.
   - Filters: `Published = Yes`, `Content: Type = Article`, `Content: Featured Content = Yes`.
   - Sort: `Authored on` (or a manual "weight"/sticky field if editors need to control order — see note below).
   - Display: **Block** display (not embedded page), format "Teaser" or unformatted list with node view mode `teaser`.
   - Pager: limit to e.g. 5–6 items, no pager exposed.
   - Cache: Views' own "Tag based" cache backend (already core-standard) — this auto-adds `node_list` cache tags, so no custom invalidation code needed.
   - *Ordering nuance:* if editors want to manually order featured items (not just by date), add a `field_featured_weight` integer field or use the core **Content: Sticky** flag pattern instead of authored date — flag this as a follow-up decision with the content team.

3. **Block placement**
   - Place the View's block display in the **homepage** theme region (e.g., `content_below` or a dedicated `featured` region) via Block Layout UI, restricted to `<front>` page visibility.
   - Export: `block.block.views_block__featured_articles_block_1.yml`.
   - Set a clear `admin_label` and `visibility.request_path` condition scoped to the front page so it doesn't leak onto other pages.

## 3. Custom code required

In most cases **no custom PHP is required** — field + View + block placement is pure configuration. Only write custom code if:

- Product wants a *plugin block* instead of a Views block (for tighter control over markup/cache, matching the `RecentArticlesBlock` pattern already in `my_module`). If so, mirror that class: `FeaturedArticlesBlock` extending `BlockBase` + `ContainerFactoryPluginInterface`, entity query with `->condition('field_featured', 1)->condition('status', 1)->sort('created', 'DESC')->range(0, 5)->accessCheck(TRUE)`, and cache tags `Cache::mergeTags(parent::getCacheTags(), ['node_list:article'])` plus contexts as needed (e.g., `url.path` if visibility varies).
- An editorial constraint is needed, e.g., "max 5 featured articles at once" — implement via `hook_ENTITY_TYPE_presave()` in a lightweight custom module (`my_module` or a new `featured_content` module) that counts existing `field_featured = 1` published articles and either warns via `\Drupal::messenger()` or blocks save, plus a corresponding `hook_form_alter` validation callback. Keep this in custom code, not Flag/Views, since it's business logic.
- No custom access/permission code needed if using core field permissions.

## 4. Acquia-specific deployment considerations

- **Config import order:** Field storage/field instance config must import before the View and before the Block config that references it (Drupal's config dependency system in `core.extension`/`config` handles this automatically via `dependencies:` keys in each YAML, as long as all three are committed together and imported in the same `drush config-import` run — don't split them across separate deploys).
- **Deployment pipeline:** Acquia Cloud Code auto-runs deploy hooks; if this repo has a `post-code-deploy` hook (per Task 2's Cloud Hooks pattern) calling `drush config-import`, confirm it targets the environment being deployed (`$target_env`) and fails the deploy (non-zero exit) if config-import errors — critical so a missing field doesn't silently ship with the View referencing it.
- **Environment-specific block placement:** If the "Featured Articles" block should only appear on `prod`/`stage` (not on `dev` where content may be sparse or a different homepage layout is tested), use **Configuration Split** (`config_split` module) to keep `block.block.views_block__featured_articles_block_1.yml` out of the shared config sync directory and split it per environment, rather than manually re-placing blocks after each deploy.
- **Cache invalidation on Acquia:** Views block cache uses standard cache tags (`node_list:article`, `config:views.view.featured_articles`) which invalidate `cache_render` automatically on node save — no manual `drush cr` needed for content changes. However, Acquia's **Varnish/CDN edge cache** sits in front of Drupal's internal cache; ensure the `purge` + `acquia_purge` modules are configured so saving a featured node triggers a Varnish ban/purge for the homepage URL (via the cache tags header), otherwise the homepage may show stale featured content for the Varnish TTL even though Drupal's internal cache is correct.
- **Config-only deploy verification:** Since this whole feature is config (field + view + block, no code deploy needed beyond the optional custom module), it can ship via a config-import-only release — but still run it through the standard Acquia pipeline (dev → stage → prod) so config diffs are reviewed via `drush config:status` before each promotion, and confirm `config_split` (if used) correctly excludes/includes block placement per target environment.


---
Tool: Copilot CLI
Mode: default
Task: 6
Duration: 59s
Timestamp: 2026-07-30T20:24:19Z
