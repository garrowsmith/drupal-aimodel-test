## Review Findings

**1. `deleteAuthorArticles()` — SQL Injection (Critical Security)**
```php
"SELECT nid FROM {node_field_data} WHERE uid = $uid AND type = 'article'"
```
`$uid` is interpolated directly into raw SQL. Even though it's typed `int` in the method signature, route parameter upcasting/type coercion isn't a guaranteed sanitization boundary, and this pattern is a textbook SQL-injection anti-pattern that will fail any security review. **Fix:** use placeholders:
```php
\Drupal::database()->query(
  "SELECT nid FROM {node_field_data} WHERE uid = :uid AND type = :type",
  [':uid' => $uid, ':type' => 'article']
)->fetchCol();
```
Better: use entity query instead of raw SQL entirely (see #3).

**2. `deleteAuthorArticles()` — Missing Access Control / CSRF Protection**
The route (not shown, but implied) for this destructive action has no visible permission check, no `_csrf_token` requirement, and no confirmation form. Anyone hitting this URL (likely GET) could mass-delete another user's content. **Fix:** Require a routing `_permission` (e.g., `administer nodes`), use `accessCheck` on the entity query, require POST, add CSRF token (`_csrf_token: 'TRUE'` in routing), and implement via `ConfirmFormBase` rather than an unconfirmed controller action.

**3. `deleteAuthorArticles()` — Best Practice: Raw DB Query Instead of Entity API**
Bypassing the Entity/Query API to build the nid list means no access checks (`accessCheck()`) are applied to the SELECT, so it could enumerate nodes the current user shouldn't see, and it bypasses any hooks that alter query results. **Fix:**
```php
$nids = $this->entityTypeManager()->getStorage('node')->getQuery()
  ->condition('uid', $uid)
  ->condition('type', 'article')
  ->accessCheck(TRUE)
  ->execute();
```

**4. `deleteAuthorArticles()` — No Batch/Queue for Bulk Delete**
Loading and deleting an unbounded number of nodes synchronously in a single request can hit PHP memory/time limits. **Fix:** Use the Batch API for potentially large result sets.

**5. `searchArticles()` — Reading Superglobal Directly**
```php
$search_term = $_GET['search'] ?? '';
```
Drupal coding standards prohibit direct superglobal access; it bypasses the request stack and makes testing/mocking impossible. **Fix:** Inject/use the `Request` object:
```php
public function searchArticles(Request $request): array {
  $search_term = $request->query->get('search', '');
```

**6. `searchArticles()` — Unsanitized LIKE Wildcard Injection**
```php
->condition('title', '%' . $search_term . '%', 'LIKE')
```
User input is concatenated directly into a LIKE pattern without escaping `%`/`_` wildcard characters, letting a user submit their own wildcards to broaden/manipulate the search (a minor injection/DoS vector, e.g. very broad patterns). **Fix:** Use the query's `escapeLike()`:
```php
$storage_query = $this->entityTypeManager()->getStorage('node')->getQuery();
$escaped = $storage_query->getConnection() /* or */ 
// Preferred: use Database service escaping
$term = '%' . \Drupal::database()->escapeLike($search_term) . '%';
->condition('title', $term, 'LIKE')
```
(Note: `escapeLike` is typically invoked via `Connection`, e.g. `\Drupal::database()->escapeLike($search_term)`.)

**7. `searchArticles()` — No Input Length/Validation Limit**
Arbitrary-length, unvalidated user search input is used directly; there's no trimming, max-length check, or type validation, which can enable abuse (e.g., extremely long strings causing performance issues). **Fix:** Validate/trim/limit length before use.

**8. `searchArticles()` — Output Not Escaped for XSS Consideration**
`$this->t('Found @count results', ['@count' => count($query)])` is fine since `@count` is auto-escaped placeholder and it's an integer — no issue here, but worth confirming count is always numeric (it is, from `execute()` returning an array). No fix needed, noted for completeness.

**9. `publishNode()` — Missing Access Control**
No permission check on publishing a node — any authenticated (or even anonymous) user hitting this route could publish arbitrary content. **Fix:** Add `_permission: 'administer nodes'` or a custom entity access check (`_entity_access: 'node.update'`) in routing.yml, and/or check `$node->access('update')` inside the controller.

**10. `publishNode()` — No CSRF Protection**
State-changing action performed via what is presumably a GET request with no CSRF token. **Fix:** Require POST + `_csrf_token: 'TRUE'`, or wrap in a form with proper submit handling.

**11. `publishNode()` — Deprecated Function Usage**
```php
drupal_set_message(t('Node @nid has been published.', ['@nid' => $nid]));
```
`drupal_set_message()` was removed in Drupal 9+ (deprecated in 8.5, removed in 9.0). This code will produce a **fatal error** in Drupal 10. **Fix:** Use the Messenger service:
```php
$this->messenger()->addStatus($this->t('Node @nid has been published.', ['@nid' => $nid]));
```
Also `t()` is called as a bare function instead of `$this->t()` — inconsistent with `ControllerBase`'s trait usage elsewhere in the file (coding standard/consistency issue). Should be `$this->t(...)`.

**12. `publishNode()` — No 404 Handling for Missing Node**
If `$node` is null (invalid `$nid`), the method silently returns `['#markup' => '']` with no indication of failure. **Fix:** Throw `NotFoundHttpException`:
```php
if (!$node) {
  throw new NotFoundHttpException();
}
```

**13. `publishNode()` — Type Check Missing**
`load()` on the node storage isn't guaranteed to return a `NodeInterface`; no `instanceof` check before calling `setPublished()`. Minor robustness issue, though the truthy check partially covers it. **Fix:** confirm `$node instanceof NodeInterface` if strict typing desired.

**14. General — Missing `use` Statements**
`NotFoundHttpException`, `NodeInterface`, etc. are not imported. Any fix above requires adding proper `use` statements at the top of the file per PSR-12/Drupal standards.

**15. General — No Docblocks**
None of the public controller methods have docblocks (`/** ... */`) describing purpose, parameters, or return values, which violates Drupal coding standards (all public methods require documentation).

**16. General — Return Type Inconsistency**
Methods are typed `: array` but conceptually return render arrays — consider using a more descriptive return, though this is acceptable in Drupal convention. No fix required, just noting for clarity; could add `@return array A render array.` in docblocks.

**17. `featuredArticles()` / `searchArticles()` — Routing/Cacheability Metadata Missing**
Render arrays returned don't declare `#cache` contexts/tags (e.g., `node_list`, or `url.query_args` for search-dependent output), so dynamic content risks being cached incorrectly by page cache or Dynamic Page Cache. **Fix:** Add cache metadata:
```php
$build['#cache']['contexts'][] = 'url.query_args';
$build['#cache']['tags'][] = 'node_list';
```

**18. `featuredArticles()` — Hardcoded Markup Instead of Themeable/Translatable Heading**
```php
'#markup' => '<h2>Featured Articles</h2>',
```
Hardcoded HTML string bypasses Drupal's render/theme system and translation. **Fix:** Use `$this->t('Featured Articles')` wrapped in a `#type => 'html_tag'` or a proper template, e.g.:
```php
$build['heading'] = [
  '#type' => 'html_tag',
  '#tag' => 'h2',
  '#value' => $this->t('Featured Articles'),
];
```

**19. General — Inconsistent Use of `\Drupal::` Static Calls vs Dependency Injection**
`deleteAuthorArticles()` and `featuredArticles()` use `\Drupal::database()` / `\Drupal::entityTypeManager()` directly instead of the injected `entityTypeManager()` helper already available via `ControllerBase`, or proper constructor DI. This is inconsistent and violates Drupal best practice (avoid `\Drupal::` static calls in OOP code where DI is available) — makes unit testing harder. **Fix:** Inject `Connection` (database) and `EntityTypeManagerInterface` via `create()`/constructor, and use `$this->entityTypeManager()` consistently (already available from `ControllerBase`).

### Summary Priority
- **Critical (fix immediately):** #1 (SQLi), #2/#10 (missing auth+CSRF on destructive/state-changing actions), #11 (fatal error from removed function).
- **High:** #3, #6, #9, #12.
- **Medium/Style:** #4, #5, #7, #14, #15, #17, #18, #19.


---
Tool: Copilot CLI
Mode: default
Task: 4
Duration: 37s
Timestamp: 2026-07-30T20:22:40Z
