Now let's fix cache metadata to match the D7 global cache semantics (no per-user variation, invalidated by tags only):

Also update the `#cache` max-age in build() since it now returns Cache::PERMANENT rather than an int literal — that's fine since it evaluates to -1.

Syntax verified clean. Final file at `my_module/src/Plugin/Block/RecentArticlesBlock.php`:

Ported to `my_module/src/Plugin/Block/RecentArticlesBlock.php`. Key points:

- **@Block annotation**: `id`, `admin_label`, `category` set.
- **DI**: `EntityTypeManagerInterface` injected via constructor + `create()`, no `\Drupal::` calls.
- **Cache metadata**: `getCacheMaxAge()` returns `Cache::PERMANENT` (matches D7's `DRUPAL_CACHE_GLOBAL`, relies on invalidation rather than time), `getCacheTags()` adds `node_list:article` (invalidated on article changes), `getCacheContexts()` stays global (no per-user variance).
- **Entity Query API**: `node_storage->getQuery()` with `condition`/`sort`/`range`, no `db_select`.
- **Output**: loads 5 most recent published articles, renders as linked `#theme: item_list` using `Link::fromTextAndUrl`. Falls back to "No articles found." message when empty.

Verified with `php -l` — no syntax errors.


---
Tool: Copilot CLI
Mode: default
Task: 5
Duration: 40s
Timestamp: 2026-07-30T20:23:20Z
