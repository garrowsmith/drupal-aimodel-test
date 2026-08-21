Here is the complete Drupal 10 Plugin Block class:

```php
<?php

namespace Drupal\my_module\Plugin\Block;

use Drupal\Core\Block\BlockBase;
use Drupal\Core\Cache\Cache;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * @Block(
 *   id = "my_module_recent_articles",
 *   admin_label = @Translation("Recent Articles"),
 *   category = @Translation("My Module"),
 * )
 */
class RecentArticlesBlock extends BlockBase implements ContainerFactoryPluginInterface {

  public function __construct(
    array $configuration,
    string $plugin_id,
    mixed $plugin_definition,
    private readonly EntityTypeManagerInterface $entityTypeManager,
  ) {
    parent::__construct($configuration, $plugin_id, $plugin_definition);
  }

  public static function create(ContainerInterface $container, array $configuration, string $plugin_id, mixed $plugin_definition): static {
    return new static(
      $configuration,
      $plugin_id,
      $plugin_definition,
      $container->get('entity_type.manager'),
    );
  }

  public function build(): array {
    $nids = $this->entityTypeManager
      ->getStorage('node')
      ->getQuery()
      ->accessCheck(TRUE)
      ->condition('type', 'article')
      ->condition('status', 1)
      ->sort('created', 'DESC')
      ->range(0, 5)
      ->execute();

    if (empty($nids)) {
      return ['#markup' => $this->t('No articles found.')];
    }

    $nodes = $this->entityTypeManager->getStorage('node')->loadMultiple($nids);

    $items = [];
    foreach ($nodes as $node) {
      $items[] = [
        '#type' => 'link',
        '#title' => $node->label(),
        '#url' => $node->toUrl(),
      ];
    }

    return [
      '#theme' => 'item_list',
      '#items' => $items,
    ];
  }

  public function getCacheMaxAge(): int {
    return Cache::PERMANENT;
  }

  public function getCacheTags(): array {
    return Cache::mergeTags(parent::getCacheTags(), ['node_list:article']);
  }

  public function getCacheContexts(): array {
    return Cache::mergeContexts(parent::getCacheContexts(), ['user.roles']);
  }

}
```

**Key migration decisions:**

| D7 pattern | D10 equivalent | Reason |
|---|---|---|
| `hook_block_info` / `hook_block_view` | `@Block` plugin annotation + `build()` | Plugin system replaces hooks |
| `db_select(...)` | `getStorage('node')->getQuery()` | Entity query API is DB-agnostic and respects entity access |
| `DRUPAL_CACHE_GLOBAL` | `Cache::PERMANENT` + explicit tags/contexts | Declarative cache metadata replaces the flag enum |
| `theme('item_list', ...)` | `#theme => 'item_list'` render array | Theme calls replaced by render arrays |
| `l($title, 'node/123')` | `#type => 'link'` + `$node->toUrl()` | Route-based URL generation replaces hardcoded paths |

**Cache metadata rationale:**

- `getCacheMaxAge()` returns `Cache::PERMANENT` — the block is invalidated by tags, not time.
- `getCacheTags()` adds `node_list:article` — Drupal invalidates this tag whenever any article node is created, updated, or deleted (available since Drupal 8.9, standard in D10).
- `getCacheContexts()` adds `user.roles` — `accessCheck(TRUE)` means node visibility can vary by role (e.g. a role with restricted node access would see a different list), so the cache must vary accordingly. If your site grants identical node access to all roles, you can safely remove this context.

---
Tool: Claude Code (Acquia LiteLLM)
Mode: default
Task: 5
Duration: 45s
Timestamp: 2026-07-30T20:31:02Z
