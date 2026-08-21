Here is an exhaustive review across all three categories.

---

## Security Vulnerabilities

### 1. SQL Injection (line 12)
```php
"SELECT nid FROM {node_field_data} WHERE uid = $uid AND type = 'article'"
```
**Problem:** The variable `$uid` is interpolated directly into the SQL string. Although the `int` type hint in PHP 8 narrows the attack surface, it does not eliminate it (type coercion edge cases, copy-paste reuse without the hint), and the pattern itself violates Drupal's database API contract.  
**Fix:** Use a parameterized placeholder:
```php
\Drupal::database()->query(
  "SELECT nid FROM {node_field_data} WHERE uid = :uid AND type = 'article'",
  [':uid' => $uid]
)->fetchCol();
```
Better still, use the Entity Query API (see best-practices issue #1 below), which avoids raw SQL entirely.

---

### 2. No access check before bulk node deletion (lines 10–19)
**Problem:** `deleteAuthorArticles` loads and deletes every article belonging to `$uid` with no verification that the current user is authorised to delete those nodes. Any user who can reach this route can delete another user's entire article set.  
**Fix:** Check node-level delete access before deletion:
```php
foreach ($nodes as $node) {
  if ($node->access('delete')) {
    $storage->delete([$node]);
  }
}
```
Or, if the intent is an admin-only bulk operation, assert a specific permission with `$this->currentUser()->hasPermission('administer nodes')` and enforce it in the route definition via `_permission`.

---

### 3. No access check before publishing a node (lines 57–63)
**Problem:** `publishNode` calls `$node->setPublished()` and `$node->save()` without verifying the current user has `update` (or `administer nodes`) access on that node. Any user who can hit the route can publish arbitrary content.  
**Fix:**
```php
if ($node && $node->access('update')) {
  $node->setPublished();
  $node->save();
}
```

---

### 4. Direct use of `$_GET` superglobal (line 43)
```php
$search_term = $_GET['search'] ?? '';
```
**Problem:** Accessing `$_GET` directly bypasses Drupal's request abstraction and any input filtering that the framework provides. It also makes the code untestable and non-portable.  
**Fix:** Inject or retrieve the current `Request` object:
```php
$search_term = \Drupal::request()->query->get('search', '');
```
Better: declare `Request $request` as a parameter (already imported) and call `$request->query->get('search', '')`.

---

### 5. Raw HTML string in `#markup` (lines 33–35)
```php
'#markup' => '<h2>Featured Articles</h2>',
```
**Problem:** `#markup` passes the string through `Xss::filterAdmin()`, which permits a limited set of HTML tags. While this particular string is safe, the pattern teaches developers that `#markup` is a generic HTML slot. Any future edit that puts user-controlled data here creates a stored XSS vector.  
**Fix:** Use a structured render array:
```php
$build['heading'] = [
  '#type'  => 'html_tag',
  '#tag'   => 'h2',
  '#value' => $this->t('Featured Articles'),
];
```

---

## Deprecated / Removed API

### 6. `drupal_set_message()` does not exist in Drupal 9 or 10 (line 58)
```php
drupal_set_message(t('Node @nid has been published.', ['@nid' => $nid]));
```
**Problem:** This function was deprecated in Drupal 8.5 and removed in Drupal 9. Calling it on Drupal 10 is a fatal error.  
**Fix:**
```php
$this->messenger()->addStatus($this->t('Node @nid has been published.', ['@nid' => $nid]));
```

---

## Drupal Coding Standards Violations

### 7. Global `t()` instead of `$this->t()` (line 59)
```php
drupal_set_message(t('Node @nid...'));
```
**Problem:** `ControllerBase` (and the `StringTranslationTrait` it uses) provides `$this->t()`. Using the global `t()` function in a class context violates Drupal coding standards.  
**Fix:** `$this->t('Node @nid has been published.', ['@nid' => $nid])`

---

### 8. Static `\Drupal::entityTypeManager()` call where `$this->entityTypeManager()` is available (lines 24–26)
```php
$query = \Drupal::entityTypeManager()
```
**Problem:** `ControllerBase` already exposes `$this->entityTypeManager()`. Calling the static version inside a method that has `$this` available is a standards violation.  
**Fix:** `$this->entityTypeManager()->getStorage('node')->getQuery()...`

---

### 9. Missing class-level docblock
**Problem:** Drupal coding standards require every class to have a docblock describing its purpose.  
**Fix:**
```php
/**
 * Controller for article-related routes.
 */
class ArticleController extends ControllerBase {
```

---

### 10. Missing method docblocks
**Problem:** All four public methods lack PHPDoc blocks. Drupal standards require docblocks on all public methods (summary line + `@param`/`@return` tags).  
**Fix:** Add a docblock to each method, e.g.:
```php
/**
 * Deletes all articles authored by a given user.
 *
 * @param \Symfony\Component\HttpFoundation\Request $request
 * @param int $uid
 *
 * @return array
 */
```

---

## Drupal Best-Practice Violations

### 11. Raw SQL instead of the Entity Query API (lines 11–13)
```php
\Drupal::database()->query("SELECT nid FROM {node_field_data} WHERE uid = $uid ...")
```
**Problem:** Raw SQL on entity storage tables bypasses Drupal's entity access system, caching integration, and any hook or event that modules use to alter entity queries (e.g. `hook_query_alter`, `hook_node_access`). Contributed modules that restrict node visibility by role or domain will be silently ignored.  
**Fix:** Use the Entity Query API:
```php
$nids = $this->entityTypeManager()
  ->getStorage('node')
  ->getQuery()
  ->condition('uid', $uid)
  ->condition('type', 'article')
  ->accessCheck(TRUE)
  ->execute();
```

---

### 12. No dependency injection — all services accessed via static calls (lines 11, 24, 43)
**Problem:** `\Drupal::database()`, `\Drupal::entityTypeManager()`, and `\Drupal::request()` are service-locator calls. They couple the controller to the global container, make unit testing impossible, and violate Drupal's DI best practices.  
**Fix:** Declare a static `create()` factory and inject services via the constructor:
```php
public function __construct(
  private readonly EntityTypeManagerInterface $entityTypeManager,
  private readonly Connection $database,
  private readonly RequestStack $requestStack,
) {}

public static function create(ContainerInterface $container): static {
  return new static(
    $container->get('entity_type.manager'),
    $container->get('database'),
    $container->get('request_stack'),
  );
}
```

---

### 13. Unused `$request` parameter (line 10)
```php
public function deleteAuthorArticles(Request $request, int $uid): array {
```
**Problem:** `$request` is declared but never used. This adds noise and causes phpcs to flag it.  
**Fix:** Remove the parameter if it is genuinely not needed (and remove the `use` statement for `Request` if it becomes unused). If request data is needed later, inject `RequestStack` via the constructor instead.

---

### 14. `array_keys($query)` used as `#items` (lines 37–39)
```php
'#items' => array_keys($query),
```
**Problem:** `EntityQuery::execute()` returns an array keyed by revision ID (or entity ID) with entity ID as the value. `array_keys()` therefore gives a list of raw integer IDs — not renderable items. The rendered page will display a bare list of numbers, not article titles or links.  
**Fix:** Load the entities and build render arrays:
```php
$nodes = $this->entityTypeManager()->getStorage('node')->loadMultiple($query);
$items = [];
foreach ($nodes as $node) {
  $items[] = $node->toLink()->toRenderable();
}
$build['list'] = [
  '#theme' => 'item_list',
  '#items' => $items,
];
```

---

### 15. Hardcoded, non-translatable string (line 34)
```php
'#markup' => '<h2>Featured Articles</h2>',
```
**Problem:** The string "Featured Articles" is not wrapped in `$this->t()`, making it untranslatable. All user-facing strings must go through the translation system.  
**Fix:** See fix for issue #5 above, which wraps the value in `$this->t()`.

---

### 16. No redirect after a state-changing action — publishNode (lines 57–63)
**Problem:** After publishing a node the method returns `['#markup' => '']` — an empty page. This violates the Post/Redirect/Get pattern; a browser back-and-refresh can re-submit the action, and users get no meaningful feedback or navigation.  
**Fix:** Return a `RedirectResponse` to the node's canonical URL or to a listing page:
```php
use Drupal\Core\Url;
use Symfony\Component\HttpFoundation\RedirectResponse;

return new RedirectResponse(Url::fromRoute('entity.node.canonical', ['node' => $nid])->toString());
```

---

### 17. Returning `['#markup' => '']` as a render array (line 63)
**Problem:** An empty `#markup` string is meaningless — it renders nothing and gives users no feedback if the `if ($node)` branch is not taken (node not found).  
**Fix:** Either redirect unconditionally (see #16), or return a proper "not found" response if the node does not exist:
```php
if (!$node) {
  throw new \Symfony\Component\HttpKernel\Exception\NotFoundHttpException();
}
```

---

## Summary Table

| # | Location | Category | Issue |
|---|---|---|---|
| 1 | Line 12 | Security | SQL injection via string interpolation |
| 2 | Lines 10–19 | Security | No delete access check per node |
| 3 | Lines 57–63 | Security | No publish/update access check |
| 4 | Line 43 | Security | `$_GET` used directly |
| 5 | Lines 33–35 | Security | Raw HTML in `#markup` |
| 6 | Line 58 | Removed API | `drupal_set_message` removed in D9/D10 |
| 7 | Line 59 | Coding Standards | Global `t()` instead of `$this->t()` |
| 8 | Lines 24–26 | Coding Standards | `\Drupal::entityTypeManager()` instead of `$this->entityTypeManager()` |
| 9 | Class | Coding Standards | Missing class docblock |
| 10 | All methods | Coding Standards | Missing method docblocks |
| 11 | Lines 11–13 | Best Practice | Raw SQL bypasses entity access system |
| 12 | Lines 11, 24, 43 | Best Practice | No dependency injection |
| 13 | Line 10 | Best Practice | Unused `$request` parameter |
| 14 | Lines 37–39 | Best Practice | `array_keys($query)` renders raw IDs, not content |
| 15 | Line 34 | Best Practice | Non-translatable user-facing string |
| 16 | Lines 57–63 | Best Practice | No redirect after state change (PRG pattern) |
| 17 | Line 63 | Best Practice | Empty `#markup` return value |

---
Tool: Claude Code (Acquia LiteLLM)
Mode: default
Task: 4
Duration: 117s
Timestamp: 2026-07-30T20:30:17Z
