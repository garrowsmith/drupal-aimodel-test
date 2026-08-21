Good — I can see the existing `my_module` conventions (PSR-4, `ContainerFactoryPluginInterface`, entity query with `accessCheck`, `Cache::PERMANENT` with `node_list:article` cache tag). No `composer.json` exists in this workspace, so I'll note that. Now I'll produce the full answer.

---

**No `composer.json` or exported config is present in this workspace** — only `my_module/` with `RecentArticlesBlock.php`. I've inspected that file to align style conventions. The plan below is grounded in that codebase context and Drupal 10 + Acquia best practice.

---

## 1. Flag module vs. boolean field

**Recommendation: boolean field `field_featured` on the `article` content type.**

| Factor | Boolean field | Flag module |
|---|---|---|
| Use case fit | Single editorial toggle owned by the node | Per-user flagging, multiple named flags, role-based permissions per flag |
| New dependencies | None — Field API is core | Adds `drupal/flag` + `drupal/flag_views`; new module = security review, update cadence, potential Acquia pipeline friction |
| Editorial UX | Checkbox directly on node edit form | Separate flag action link outside the form, less discoverable |
| Views integration | Native filter/sort, no joins needed | Requires Flag's Views relationship (extra complexity, extra query) |
| Acquia deploy risk | Config-only export, no new contrib | New module must be composer-required, added to `core.extension.yml`, reviewed against Acquia's `acquia_required_scrub` list |

Flag is the right tool when flagging is **user-specific** (e.g., "save for later" per authenticated user) or you need multiple flag types with per-role permissions. Here the requirement is a single **editorial** "is this featured?" toggle set by content editors — a boolean field has zero new dependencies, is directly queryable in a View, is trivially config-exportable, and matches the simplest viable solution. Use the field.

---

## 2. Configuration changes

### a. Field on the `article` content type

Two config files are produced by `drush config-export` after creating via Field UI:

**`field.storage.node.field_featured.yml`**
```yaml
langcode: en
status: true
dependencies:
  module:
    - node
id: node.field_featured
field_name: field_featured
entity_type: node
type: boolean
settings:
  on_label: 'Featured'
  off_label: 'Not featured'
module: core
locked: false
cardinality: 1
translatable: true
```

**`field.field.node.article.field_featured.yml`**
```yaml
langcode: en
status: true
dependencies:
  config:
    - field.storage.node.field_featured
    - node.type.article
id: node.article.field_featured
field_name: field_featured
entity_type: node
bundle: article
label: 'Featured Content'
description: ''
required: false
default_value:
  - value: 0
```

Add it to the article form display (edit widget to "Single on/off checkbox") and include it in the `core.entity_form_display.node.article.default.yml` and `core.entity_view_display.node.article.*.yml` config exports.

### b. View: "Featured Articles"

Create a new View with a **Block display** (not a Page). The relevant YAML (abbreviated):

**`views.view.featured_articles.yml`** (key fields):
```yaml
id: featured_articles
label: 'Featured Articles'
module: views
dependencies:
  config:
    - field.storage.node.field_featured
  module:
    - node
    - user
display:
  default:
    display_options:
      filters:
        status:
          field: status
          value: '1'
        type:
          field: type
          value:
            article: article
        field_featured_value:
          field: field_featured_value
          value: '1'
      sorts:
        created:
          field: created
          order: DESC
      pager:
        type: some
        options:
          items_per_page: 5
      cache:
        type: tag
      row:
        type: entity:node
        options:
          view_mode: teaser
  block_1:
    display_plugin: block
    display_options:
      display_extenders: {}
```

**Ordering note:** if editors need manual ordering (not just newest-first), add a `field_featured_weight` integer field or repurpose the core **Sticky** field as a secondary sort. Flag this as a follow-up decision with the content team before building.

### c. Block placement

Place the View's block display via Block Layout UI, restricted to `<front>` page visibility:

**`block.block.views_block__featured_articles_block_1.yml`** (key fields):
```yaml
id: views_block__featured_articles_block_1
theme: MY_THEME
region: content  # adjust to your theme's homepage region
weight: -10
plugin: 'views_block:featured_articles-block_1'
settings:
  label: 'Featured Articles'
  label_display: visible
visibility:
  request_path:
    id: request_path
    pages: <front>
    negate: false
dependencies:
  config:
    - views.view.featured_articles
  module:
    - views
  theme:
    - MY_THEME
```

---

## 3. Custom code

**For most projects, no custom PHP is required** — field + View + block placement is pure configuration and ships as YAML.

However, looking at `my_module/src/Plugin/Block/RecentArticlesBlock.php`, the project already uses a custom block plugin pattern. If you want to keep consistency (tighter markup control, same caching pattern, avoids Views overhead), add a `FeaturedArticlesBlock` to the same module:

**`my_module/src/Plugin/Block/FeaturedArticlesBlock.php`**

```php
<?php

namespace Drupal\my_module\Plugin\Block;

use Drupal\Core\Block\BlockBase;
use Drupal\Core\Cache\Cache;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Link;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\Url;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * @Block(
 *   id = "my_module_featured_articles",
 *   admin_label = @Translation("Featured Articles"),
 *   category = @Translation("Lists (Views)")
 * )
 */
class FeaturedArticlesBlock extends BlockBase implements ContainerFactoryPluginInterface {

  protected EntityTypeManagerInterface $entityTypeManager;

  public function __construct(array $configuration, $plugin_id, $plugin_definition, EntityTypeManagerInterface $entity_type_manager) {
    parent::__construct($configuration, $plugin_id, $plugin_definition);
    $this->entityTypeManager = $entity_type_manager;
  }

  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition) {
    return new static($configuration, $plugin_id, $plugin_definition,
      $container->get('entity_type.manager')
    );
  }

  public function build() {
    $storage = $this->entityTypeManager->getStorage('node');

    $nids = $storage->getQuery()
      ->condition('type', 'article')
      ->condition('status', 1)
      ->condition('field_featured', 1)
      ->sort('created', 'DESC')
      ->range(0, 5)
      ->accessCheck(TRUE)
      ->execute();

    if (empty($nids)) {
      return ['#markup' => $this->t('No featured articles.')];
    }

    $nodes = $storage->loadMultiple($nids);
    $items = [];
    foreach ($nodes as $node) {
      $items[] = Link::fromTextAndUrl(
        $node->label(),
        Url::fromRoute('entity.node.canonical', ['node' => $node->id()])
      );
    }

    return [
      '#theme' => 'item_list',
      '#items' => $items,
      '#cache' => [
        'max-age' => $this->getCacheMaxAge(),
        'contexts' => $this->getCacheContexts(),
        'tags' => $this->getCacheTags(),
      ],
    ];
  }

  public function getCacheMaxAge() {
    return Cache::PERMANENT;
  }

  public function getCacheTags() {
    // Invalidates whenever any article is created/updated/deleted,
    // matching the node_list:article tag used in RecentArticlesBlock.
    return Cache::mergeTags(parent::getCacheTags(), ['node_list:article']);
  }

  public function getCacheContexts() {
    return parent::getCacheContexts();
  }

}
```

This mirrors `RecentArticlesBlock` exactly — same DI pattern, same cache tag strategy — with the addition of `->condition('field_featured', 1)`.

**Optional: "max N featured" editorial guard**

If the content team needs to cap concurrent featured articles (e.g., max 5), add to `my_module.module`:

```php
/**
 * Implements hook_ENTITY_TYPE_presave().
 */
function my_module_node_presave(\Drupal\node\NodeInterface $node) {
  if ($node->bundle() !== 'article' || !$node->field_featured->value) {
    return;
  }
  // Don't count the node being saved (it may already be featured).
  $existing = \Drupal::entityQuery('node')
    ->condition('type', 'article')
    ->condition('status', 1)
    ->condition('field_featured', 1)
    ->condition('nid', $node->id(), '<>')
    ->accessCheck(FALSE)
    ->count()
    ->execute();

  if ($existing >= 5) {
    \Drupal::messenger()->addWarning(t('Maximum of 5 featured articles reached. This article is saved but not displayed as featured until another is unfeatured.'));
    // To hard-block, throw a \Drupal\Core\Entity\EntityStorageException here instead.
  }
}
```

---

## 4. Acquia-specific deployment considerations

### Config import order

Drupal's config system resolves dependencies automatically via the `dependencies:` keys in each YAML. As long as all three files — `field.storage.node.field_featured.yml`, `field.field.node.article.field_featured.yml`, and `views.view.featured_articles.yml` — are committed together and imported in **one `drush config-import` run**, Drupal's config importer resolves the order correctly. **Do not split them across separate deploys.** If `views.view.featured_articles.yml` lands without the field storage, the import will fail with a missing dependency error that's harder to diagnose in a Cloud Hook.

### Post-deploy Cloud Hook

If this repo follows the Cloud Hook pattern from Task 2 (`hooks/dev/post-code-deploy/config-import.sh`), confirm:

1. The hook calls `drush config-import --yes` and propagates the exit code (`exit $?`).
2. The deploy is marked failed on non-zero exit — a missing field dependency silently continuing would ship a broken View.
3. Duplicate hooks exist for `test/` and `prod/` (or a shared `hooks/common/post-code-deploy/` hook), since the `post-code-deploy` directory is environment-scoped on Acquia.

### Environment-specific block placement

Block placement is stored in config (`block.block.*.yml`) and is environment-agnostic by default — the same block placement ships to dev, stage, and prod. If the homepage layout differs between environments (common: dev has a different page layout for testing), use **`config_split`** to exclude `block.block.views_block__featured_articles_block_1.yml` from the default sync and include it only in the `prod` / `stage` split configs. Without `config_split`, manually re-placing the block after each config import on dev will be overwritten on the next import.

### Cache invalidation

Two layers to consider:

**Drupal internal cache (`cache_render`):** The `node_list:article` cache tag on the block (or the Views tag-based cache) automatically invalidates on any article node save — no manual `drush cr` needed for content changes. A `drush cr` is only needed after config import or code deploy, which the Cloud Hook handles.

**Acquia Varnish/CDN edge cache:** Drupal's internal cache invalidating does not flush Varnish. Varnish sits in front and serves the cached homepage for its TTL regardless. Ensure:
- `drupal/purge` and `drupal/acquia_purge` (or `drupal/varnish_purge`) are installed and configured.
- The purger is set to ban/purge by cache tag — when a node with `field_featured = 1` is saved, the `node_list:article` tag propagates via `X-Drupal-Cache-Tags` headers and triggers a Varnish purge for the homepage URL.
- On Acquia Cloud Next / Shield environments, the Acquia Purge module handles this via the Acquia Edge CDN API; verify the purger type matches your environment tier (Acquia Cloud vs Cloud Next have different purge endpoints).
- Test this explicitly: save an article with `field_featured = 1` and confirm the homepage refreshes within one request, not after the Varnish TTL expires.

### Config-only release path

Since this feature ships as config + one PHP file (the block plugin), it can be packaged as:
- A config-only PR if using the Views approach (no PHP changes)
- A standard code + config PR if using the custom block plugin

Either way, verify the config diff on each environment before promotion using `drush config:status` — it should show only the new field, view, and block YAMLs as pending, nothing unexpected. On Acquia, config drift between environments (caused by UI edits that were never exported) is the most common cause of `config-import` failures during deploy.

---
Tool: Claude Code (Acquia LiteLLM)
Mode: default
Task: 6
Duration: 101s
Timestamp: 2026-07-30T20:32:43Z
