Ranked by likelihood (Acquia Varnish + Purge + Drupal 10 stack), most common first.

## 1. Something on page trigger `page_cache_kill_switch` — kill full-page cache
Any element on homepage (CSRF form, contact block, messages, tempstore write, `\Drupal::service('page_cache_kill_switch')->trigger()`) mark whole response uncacheable. View's render cache fine internal, but Page Cache/Dynamic Page Cache skip entire page → Varnish never get cacheable response.

**Diagnose:**
```
curl -sI https://example.com/ | grep -iE "X-Drupal-Cache|Cache-Control|Set-Cookie"
grep -rn "page_cache_kill_switch" web/modules/custom web/themes/custom
```
No `X-Drupal-Dynamic-Cache: HIT` header, or `Cache-Control: private` = confirm.

**Fix:** find module/form calling kill switch on homepage, move it off homepage or lazy-load via BigPipe/AJAX so rest of page still cache.

## 2. Session cookie set for anonymous (SESS/CSRF) → Varnish pass
Any form with CSRF token, or module starting session (e.g. contact form, comment form, flag module) set `SESS*` cookie even for anonymous. Acquia default VCL pass on `Set-Cookie` present.

**Diagnose:**
```
curl -sc - https://example.com/ | grep SESS
curl -sI https://example.com/ | grep -i set-cookie
```
Cookie present on anonymous first hit = confirm.

**Fix:** remove session-starting form/element from homepage, or use `\Drupal::service('session')->set()` avoidance, lazy-render offending block via placeholder so main page stay session-free.

## 3. Purge module invalidate tags too often/broadly
Cron-driven purge queue or content save invalidate broad tag (e.g. `node_list`, `config:views.view.*`) that view's cache tags include, wiping cache well before 1hr max-age.

**Diagnose:**
```
drush purge:queue-status
drush purge:debug-queuer
drush sqlq "SELECT cid, expire, tags FROM cache_render WHERE cid LIKE '%views_block%'"
```
Check tags column — overly broad tag list = confirm.

**Fix:** narrow view's cache tags (custom cache plugin or `getCacheTags()` override), or tune Purge invalidation to specific tags/paths not global list tag.

## 4. Cache contexts vary per request (defeat reuse despite max-age)
Block/view use context like `user`, `session`, `url.query_args`, or exposed filter default from query string → each request build unique cache ID, no real reuse even inside 1hr window.

**Diagnose:**
```
drush config:get views.view.VIEWNAME display.block_1.display_options.cache
drush php:eval "print_r(\Drupal\views\Views::getView('VIEWNAME')->display_handler->getCacheMetadata()->getCacheContexts());"
```
Look for `user`, `session`, `url.query_args` in context list.

**Fix:** strip unneeded contexts (`#cache['contexts']` override in block build), or if legit needed context, accept per-context caching (still fine, just not single shared entry) — but remove accidental ones e.g. from unrelated exposed filter default.

## 5. Acquia Varnish/reverse-proxy trust misconfig in `settings.php`
Missing/wrong `reverse_proxy` + `reverse_proxy_addresses`/`trusted_host_patterns` cause Drupal misjudge scheme/host per request → cache key mismatch, or Acquia VCL strip config wrong so query string/utm params vary URL.

**Diagnose:**
```
grep -n "reverse_proxy" docroot/sites/default/settings.php
curl -sI "https://example.com/?utm_source=x" | grep -i x-varnish
```
Compare `X-Varnish` id across repeat hits with/without query params.

**Fix:** confirm `$settings['reverse_proxy'] = TRUE;` and correct Acquia LB IPs set (Acquia usually handle this in included `settings.inc`, don't duplicate); ensure Acquia Purge VCL strip tracking params (default `vcl_strip_cookies`/query normalize snippet present).

## 6. Internal Page Cache / Dynamic Page Cache module disabled
Basic but check first if above all pass.

**Diagnose:**
```
drush pm:list --status=enabled | grep -iE "page_cache|dynamic_page_cache"
```

**Fix:** `drush pm:enable page_cache dynamic_page_cache` (core modules, should be on by default in D10).

---

Quick overall header check anytime:
```
curl -sI https://example.com/ | grep -iE "X-Drupal-Cache|X-Drupal-Dynamic-Cache|Cache-Control|Age|X-Varnish|Set-Cookie"
```
`X-Drupal-Cache: HIT` + `Age` increasing across Varnish hits = working. Missing or `Age: 0` every time = pick cause 1–2 first, most common on Acquia homepage setups.

---
Tool: Claude Code (Sonnet 5)
Task: 3
Model: anthropic.claude-sonnet-5
