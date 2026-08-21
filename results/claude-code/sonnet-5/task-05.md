```php
<?php

namespace Drupal\my_module\Plugin\Block;

use Drupal\Core\Block\Attribute\Block;
use Drupal\Core\Block\BlockBase;
use Drupal\Core\Cache\Cache;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Link;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Symfony\Component\DependencyInjection\ContainerInterface;

#[Block(
  id: "my_module_recent_articles",
  admin_label: new TranslatableMarkup("Recent Articles"),
  category: new TranslatableMarkup("Content"),
)]
class RecentArticlesBlock extends BlockBase implements ContainerFactoryPluginInterface {

  use StringTranslationTrait;

  protected $entityTypeManager;

  public function __construct(array $configuration, $plugin_id, $plugin_definition, EntityTypeManagerInterface $entity_type_manager) {
    parent::__construct($configuration, $plugin_id, $plugin_definition);
    $this->entityTypeManager = $entity_type_manager;
  }

  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition) {
    return new static($configuration, $plugin_id, $plugin_definition, $container->get('entity_type.manager'));
  }

  public function build() {
    $node_storage = $this->entityTypeManager->getStorage('node');
    $nids = $node_storage->getQuery()
      ->accessCheck(TRUE)
      ->condition('type', 'article')
      ->condition('status', 1)
      ->sort('created', 'DESC')
      ->range(0, 5)
      ->execute();

    if (empty($nids)) {
      return ['#markup' => $this->t('No articles found.')];
    }

    $nodes = $node_storage->loadMultiple($nids);
    $items = [];
    foreach ($nodes as $node) {
      $items[] = Link::createFromRoute($node->label(), 'entity.node.canonical', ['node' => $node->id()]);
    }

    return ['#theme' => 'item_list', '#items' => $items];
  }

  public function getCacheMaxAge() { return Cache::PERMANENT; }
  public function getCacheTags() { return Cache::mergeTags(parent::getCacheTags(), ['node_list']); }
  public function getCacheContexts() { return parent::getCacheContexts(); }
}
```

Key ports:
- `#[Block]` attribute annotation (D10 style, D10.2+). Old docblock `@Block` needed if target <10.2.
- Entity query replace `db_select`, `accessCheck(TRUE)` explicit (D10 require it).
- `Link::createFromRoute` not `l()`.
- Cache: PERMANENT + `node_list` tag = invalidate on node change. No per-user context needed — content same for all → `getCacheContexts()` stays parent default.

---
Tool: Claude Code (Sonnet 5)
Task: 5
Model: anthropic.claude-sonnet-5
