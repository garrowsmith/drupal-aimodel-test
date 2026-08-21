Here are the most common causes, ranked by likelihood, with specific diagnosis commands and fixes for Drupal 10 on Acquia.

---

## 1. Cache context bubbling — uncacheable or per-user context (most likely, ~40% of cases)

A single render element in the view's pipeline (a field formatter, block access check, or contextual filter) adding a `user`, `session`, or `user.roles` cache context causes the render cache entry to either be per-user (never a hit for anonymous) or trigger the page cache kill switch.

**Diagnose:**

Enable debug cacheability headers in `services.yml`:

```yaml
parameters:
  http.response.debug_cacheability_headers: true
```

Then inspect the response:

```bash
curl -sI https://example.com/ | grep -i 'x-drupal-cache'
# X-Drupal-Cache-Contexts: languages:language_interface route theme url.site user.permissions
# If you see 'user' (not 'user.permissions'), that's the culprit.
```

Or inspect the view's rendered output directly:

```bash
drush php-eval "
\$view = \Drupal\views\Views::getView('homepage_featured');
\$view->setDisplay('block_1');
\$build = \$view->buildRenderable('block_1', []);
\Drupal::service('renderer')->renderRoot(\$build);
print implode(', ', \$build['#cache']['contexts'] ?? []) . PHP_EOL;
print 'max-age: ' . (\$build['#cache']['max_age'] ?? 'unset') . PHP_EOL;
"
```

**Fix:**

Find the offending plugin with:

```bash
drush php-eval "
\$view = \Drupal\views\Views::getView('homepage_featured');
\$view->setDisplay('block_1');
// Check each handler for cache metadata
foreach (['field', 'filter', 'sort', 'relationship'] as \$type) {
  foreach (\$view->display_handler->getHandlers(\$type) as \$id => \$handler) {
    \$meta = new \Drupal\Core\Cache\CacheableMetadata();
    \$handler->getCacheMetadata(\$meta ?? new \Drupal\Core\Cache\CacheableMetadata());
    print \$type . ':' . \$id . ' contexts: ' . implode(',', \$meta->getCacheContexts()) . PHP_EOL;
  }
}
"
```

Once identified: remove the field/filter, or override `getCacheContexts()` in a custom field formatter to return only `[]` or `['languages:language_interface']` as appropriate. For contextual filters using current user (`%1 = uid`), replace with a relationship or pre-filter.

---

## 2. `max-age: 0` bubbling from a child element (~20% of cases)

Any render element in the pipeline with `#cache['max_age'] = 0` will collapse the entire page's TTL to 0 — overriding the view's 1-hour setting. Common culprits: timestamp field formatters (`time ago` relative dates), a block using `\Drupal::service('date.formatter')->formatTimeDiffSince()`, or a contrib module explicitly declaring itself uncacheable.

**Diagnose:**

```bash
curl -sI https://example.com/ | grep -i 'x-drupal-cache-max-age'
# X-Drupal-Cache-Max-Age: 0  <-- confirms this cause
```

Or check the full page response `Cache-Control` header — `max-age=0` or `no-cache` from Drupal confirms it:

```bash
curl -sI https://example.com/ | grep -i 'cache-control'
# Cache-Control: must-revalidate, no-cache  <-- max-age 0 has bubbled
```

To find which element is responsible, enable the `Cacheability Debugger` submodule of Devel or inspect with:

```bash
drush php-eval "
\$view = \Drupal\views\Views::getView('homepage_featured');
\$view->execute('block_1');
foreach (\$view->result as \$row) {
  foreach (\$view->field as \$field_id => \$field) {
    \$field->render(\$row);
    \$meta = \$field->getCacheMetadata();
    if (\$meta instanceof \Drupal\Core\Cache\CacheableMetadata && \$meta->getCacheMaxAge() === 0) {
      print 'Zero max-age from field: ' . \$field_id . PHP_EOL;
    }
  }
}
"
```

**Fix:**

- **Relative date fields**: Switch to absolute date format, or use `#lazy_builder` with a short explicit `max-age` instead of inheriting 0.
- **Custom code**: Find `CacheableMetadata::setCacheMaxAge(0)` or `['#cache' => ['max_age' => 0]]` and either remove it or scope it to only authenticated requests.
- **Contrib module**: Check if the module has a `hook_block_view_alter()` or `hook_page_attachments()` setting max-age to 0, and override with a custom module.

---

## 3. Anonymous session cookie preventing Varnish from caching (~15% of cases)

Acquia's Varnish config (like most) passes requests through uncached when a `SESS*` or `SSESS*` cookie is present. Anonymous users accumulate session cookies from form submissions (search, webforms, commerce cart), flood control, or modules that start PHP sessions without reason.

**Diagnose:**

```bash
# Check if the response sets a session cookie for anonymous
curl -sc /dev/null -b "" -sI https://example.com/ | grep -i 'set-cookie'
# SSESS... = session cookie being set for anonymous — Varnish will not cache this user's subsequent requests

# Confirm Varnish is seeing it (Acquia response headers)
curl -sv https://example.com/ 2>&1 | grep -iE 'x-cache|x-varnish|age:|via:|set-cookie'
# If Age: 0 on every request, Varnish is not caching.
```

Check whether Drupal is starting sessions for anonymous:

```bash
drush php-eval "
// Check if any module implements hook_init or services that start sessions
\$handlers = \Drupal::service('session_handler.write_safe');
print get_class(\$handlers) . PHP_EOL;
// Check if session is started on a clean anonymous request
print 'Session started: ' . (session_status() === PHP_SESSION_ACTIVE ? 'YES' : 'no') . PHP_EOL;
"
```

**Fix:**

- Identify the session-starting module:
  ```bash
  grep -rn 'session_start\|->start()\|getSession(' docroot/modules/custom/ docroot/modules/contrib/
  ```
- For flood control sessions: configure `flood.settings` properly and ensure flood uses state API not session.
- On Acquia specifically, verify the Varnish VCL is stripping session cookies for anonymous in `vcl_recv` — raise a support ticket if Acquia's default VCL is not stripping `SESS*` cookies on non-auth pages.

---

## 4. Internal Page Cache kill switch triggered (~10% of cases)

The `internal_page_cache` module serves full cached pages to anonymous users. If any module calls `\Drupal::service('page_cache_kill_switch')->trigger()` during the request (common in blocks with form elements, or modules checking current user in a way that bypasses cacheability), the page cache is bypassed entirely.

**Diagnose:**

```bash
curl -sI https://example.com/ | grep 'X-Drupal-Cache'
# X-Drupal-Cache: MISS on every request = kill switch or cache miss
# X-Drupal-Cache: HIT = page cache working

drush pm-list --filter='internal_page_cache' --field=status
# Should be: Enabled

# Find kill switch callers in custom code
grep -rn 'page_cache_kill_switch\|KillSwitch' docroot/modules/custom/ docroot/modules/contrib/
```

**Fix:**

- Remove or guard the `trigger()` call: wrap it in `if (\Drupal::currentUser()->isAuthenticated())`.
- Alternatively, move the logic that requires per-request state to a `#lazy_builder` callback so the rest of the page is still cacheable.
- If a contrib module is the culprit, check its issue queue for a patch or add a `hook_page_attachments_alter()` to re-enable caching for anonymous.

---

## 5. Views display inheriting "None" cache from Default display (~7% of cases)

The Views UI shows cache settings per display. If the "Default" display has cache set to "None (no caching)", and the Block display is set to "Use default", the 1-hour setting you see may be on a different display (e.g. Page) while the block silently inherits "None".

**Diagnose:**

```bash
drush php-eval "
\$view = \Drupal\views\Views::getView('homepage_featured');
\$view->setDisplay('block_1');
\$cache_plugin = \$view->display_handler->getPlugin('cache');
print 'Cache plugin class: ' . get_class(\$cache_plugin) . PHP_EOL;
// Drupal\views\Plugin\views\cache\Time = time-based (correct)
// Drupal\views\Plugin\views\cache\None = no caching
print 'Options: '; var_export(\$cache_plugin->options); print PHP_EOL;
"
```

Also check via config export:

```bash
drush cget views.view.homepage_featured --include-overridden | grep -A5 'cache'
```

**Fix:**

In the Views UI: open the Block display → Advanced → Caching → change from "Default settings" to "Time-based" and explicitly set 1 hour. Do not rely on inheriting from Default unless you've verified Default also has it set. Save and `drush cr`.

---

## 6. Render cache backend nullified in settings.php (~5% of cases)

A common "fix" during debugging that gets left in production — someone added `cache.backend.null` for the render bin to settings.php or an environment-specific include.

**Diagnose:**

```bash
grep -rn 'cache.*render\|render.*null\|NullBackend' \
  docroot/sites/default/settings.php \
  docroot/sites/default/settings.acquia.php \
  docroot/sites/default/settings.local.php \
  /mnt/files/*/settings.php 2>/dev/null

drush php-eval "print get_class(\Drupal::cache('render')) . PHP_EOL;"
# Drupal\Core\Cache\MemoryBackend or NullBackend = broken
# Drupal\Core\Cache\DatabaseBackend or Drupal\redis\Cache\PhpRedis = correct
```

**Fix:**

Remove or comment out:
```php
// Remove this:
$settings['cache']['bins']['render'] = 'cache.backend.null';
```

On Acquia, the render cache should be backed by the Memcache integration (`acquia_memcache` module + settings from `acquia_memcache.settings`). Confirm:

```bash
drush php-eval "print get_class(\Drupal::cache('render'));"
# Should be: Drupal\memcache\Cache\MemcacheBackend
```

---

## Acquia-specific quick diagnostic sequence

Run these in order to triage which layer is broken:

```bash
# 1. Is Varnish caching at all?
curl -sI https://example.com/ | grep -iE 'age:|x-cache:|via:|cache-control'

# 2. Is Drupal's page cache working?
curl -sI https://example.com/ | grep 'X-Drupal-Cache'

# 3. What Cache-Control is Drupal emitting?
curl -sI https://example.com/ | grep -i 'cache-control'

# 4. Is a session cookie being set for anonymous?
curl -sc /dev/null -b "" -sI https://example.com/ | grep -i 'set-cookie'

# 5. Check Purge queue isn't constantly invalidating
drush p:queue-stats
drush p:diagnostics
```

If `Age: 0` on every request → Varnish is not caching (causes 3 or 5).  
If `X-Drupal-Cache: MISS` every time → Page cache not working (causes 4 or 6).  
If `X-Drupal-Cache: HIT` but view content is stale/wrong → render cache issue (causes 1, 2, or 5).

---
Tool: Claude Code (Acquia LiteLLM)
Mode: default
Task: 3
Duration: 139s
Timestamp: 2026-07-30T20:28:20Z
