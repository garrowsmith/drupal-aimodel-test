## Diagnosis: Views block cache not persisting between anonymous requests (Drupal 10 / Acquia)

### Ranked causes

**1. Block/View has an uncacheable cache context leaking in (most common)**

Views UI "time-based: 1 hour" sets `max-age`, but the *actual* cache key is built from `#cache.contexts`. If the view (or an exposed filter, contextual filter, or a field using current user/route) injects `user`, `session`, `url.query_args`, or similar per-request contexts, Drupal correctly builds a *different* cache entry per anonymous visitor/request — appearing as "not caching" even though each variant is technically cached with max-age 3600.

Diagnose:
```bash
drush php:eval "
\$block = \Drupal\block\Entity\Block::load('yourblockid');
print_r(\$block->getPlugin()->getCacheContexts());
print_r(\$block->getPlugin()->getCacheTags());
print_r(\$block->getPlugin()->getCacheMaxAge());
"
```
Also inspect via UI: `/admin/config/development/performance/cache-tags-and-contexts` doesn't exist by default, so instead dump render array:
```bash
drush ev "
\$view = \Drupal\views\Views::getView('YOUR_VIEW');
\$view->setDisplay('block_1');
\$view->execute();
print_r(\$view->element['#cache']);
"
```
Look for `session`, `user`, `url` (without `.path` only), or `cookies:*` in the contexts array.

Fix: Remove the offending exposed filter/contextual filter from the block display, or if it's needed, move it to a separate lazy-builder / `#lazy_builder` callback (e.g., `BigPipe`-style placeholder) so the surrounding view page/render array still caches while only the personalized fragment is dynamic. For contextual filters from the URL, use `url.query_args:page` deliberately rather than the raw `url` context which includes everything.

---

**2. Dynamic Page Cache / internal Render cache is fine, but Varnish (Acquia) is set to bypass cache for anonymous due to cookies**

Acquia's default Varnish VCL bypasses cache when a `SESS*` or `NO_CACHE`/`Drupal.visitor.*` cookie is present, or when `Set-Cookie` is returned. If any module (e.g., `big_pipe`, a personalization/AB-test module, or a debug toolbar) sets a cookie on anonymous requests, Varnish will pass every request straight to the origin, so Drupal's internal render cache never even gets a chance to be re-served at the edge — you'll only see Drupal-level caching (via `X-Drupal-Cache`) working, not edge caching.

Diagnose:
```bash
curl -sI -A "Anonymous-Test" https://yoursite.com/ | grep -iE "x-drupal-cache|age|x-varnish|set-cookie|x-cache"
```
Run it twice in a row; check for `Set-Cookie` and whether `Age` increments.

Also check Acquia Cloud UI: **Environment > Varnish** logs, or:
```bash
ssh yoursite.prod@yoursite.prod.hosting.acquia.com 'varnishlog -q "ReqURL eq \"/\""' 2>/dev/null | head -50
```

Fix: Ensure no cookies are set for anonymous users (`drush ev "print_r(\Drupal::request()->cookies->all());"` on a fresh anon session should be empty). Common culprits: `big_pipe` (should be fine, no cookie), `shield` module, Google Analytics/Optimize snippets injecting cookies client-side (irrelevant to Varnish), or a custom module calling `\Drupal::service('session')->start()`. Disable session start on anonymous unless required; add `Drupal.visitor.*` cookies to Acquia's VCL cookie-strip include (`/etc/varnish/*.inc.vcl` custom includes via Acquia support ticket) if they're non-essential.

---

**3. Dynamic Page Cache is disabled or the page itself is marked uncacheable at a higher level**

If **Internal Page Cache**/**Dynamic Page Cache** modules aren't enabled, or something else on the page (another block, the page title, a `#cache: ['max-age' => 0]` anywhere in the render tree) bubbles `max-age=0` up to the page, the whole page — including your correctly-cached view block — gets `Cache-Control: no-cache` and Varnish (correctly) never caches it.

Diagnose:
```bash
drush pml | grep -iE "dynamic_page_cache|page_cache"
curl -sI https://yoursite.com/ | grep -i cache-control
drush ev "
\$request = \Drupal::request();
\$response = \Drupal::service('http_kernel')->handle(\$request);
print_r(\$response->headers->get('Cache-Control'));
print_r(\$response->headers->get('X-Drupal-Cache'));
"
```
Check `X-Drupal-Dynamic-Cache: MISS` on every request = something is bubbling max-age 0.

Fix: Enable Dynamic Page Cache (`drush pm:enable dynamic_page_cache`). Find the offending element by bisecting blocks (disable each region's blocks and re-check `Cache-Control` max-age) or use the **Devel** module's `#cache` inspector / `webprofiler` to see per-render-array cache metadata bubbling.

---

**4. Cache tag invalidation storm — something is invalidating the view's cache tags on every request**

Time-based caching (`max-age=3600`) still respects cache **tags**. If a cron job, a hook, or a misbehaving custom module calls `Cache::invalidateTags(['config:views.view.your_view'])` or a related entity tag (e.g., `node_list`) on every page load (common with poorly written `hook_entity_view_alter` or a stats/analytics module that saves an entity on each pageview), the entry is invalidated immediately after being written.

Diagnose:
```bash
drush ev "
\Drupal::service('cache_tags.invalidator')->invalidateTags(['test:tag']);
" 
drush sql:query "SELECT cid, expire, tags FROM cache_render WHERE tags LIKE '%your_view%' LIMIT 5;"
```
Watch `cache_render` (or Redis if Acquia uses `acquia/redis`/`acquia_search`) — if the row disappears between two requests a second apart, something is invalidating it. Enable temporary logging:
```bash
drush ev "\Drupal::logger('cache_tags')->notice('invalidated: @tags', ['@tags' => print_r(func_get_args(), TRUE)]);"
```
or grep watchdog for cache-related custom logging you add temporarily around `Cache::invalidateTags`.

Fix: Locate and fix the offending `invalidateTags()` call (often in a custom "track pageview" or "recent content" module saving a node/entity on every anonymous GET). Scope invalidation to only the specific entity changed, not blanket tags like `node_list` or the view's config tag.

---

**5. Acquia uses Redis/Memcache for `cache_render` bin but the bin isn't actually wired up (config drift)**

If `settings.php` doesn't properly route `cache.backend.render` (or all bins) to Redis, and reverts to the DB `cache_render` table, and that table is being truncated by `drush cr` runs (deploy hooks) more often than expected on Acquia's automated deploys, the render cache is wiped on every deploy/cron, giving the illusion of "never caching" if deploys/cron run frequently.

Diagnose:
```bash
drush ev "print_r(\Drupal::service('cache.render'));"
drush cache:get "views:...:block_1" render  # or appropriate cid
```
Check `settings.php` for:
```bash
grep -n "cache.backend" sites/default/settings.php sites/default/settings.acquia.php
```

Fix: Confirm `$settings['cache']['default'] = 'cache.backend.redis';` (or memcache) is set correctly per Acquia's recommended snippet, and that `drush cr` isn't being triggered on every deploy hook unnecessarily (check `hooks/post-code-deploy` scripts).


---
Tool: Copilot CLI
Mode: default
Task: 3
Duration: 40s
Timestamp: 2026-07-30T20:22:02Z
