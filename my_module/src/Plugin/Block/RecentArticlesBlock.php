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
 * Provides a "Recent Articles" block.
 *
 * @Block(
 *   id = "my_module_recent_articles",
 *   admin_label = @Translation("Recent Articles"),
 *   category = @Translation("Lists (Views)")
 * )
 */
class RecentArticlesBlock extends BlockBase implements ContainerFactoryPluginInterface {

  /**
   * The entity type manager.
   *
   * @var \Drupal\Core\Entity\EntityTypeManagerInterface
   */
  protected $entityTypeManager;

  /**
   * Constructs a new RecentArticlesBlock.
   *
   * @param array $configuration
   *   A configuration array containing information about the plugin instance.
   * @param string $plugin_id
   *   The plugin_id for the plugin instance.
   * @param mixed $plugin_definition
   *   The plugin implementation definition.
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entity_type_manager
   *   The entity type manager service.
   */
  public function __construct(array $configuration, $plugin_id, $plugin_definition, EntityTypeManagerInterface $entity_type_manager) {
    parent::__construct($configuration, $plugin_id, $plugin_definition);
    $this->entityTypeManager = $entity_type_manager;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition) {
    return new static(
      $configuration,
      $plugin_id,
      $plugin_definition,
      $container->get('entity_type.manager')
    );
  }

  /**
   * {@inheritdoc}
   */
  public function build() {
    $node_storage = $this->entityTypeManager->getStorage('node');

    $query = $node_storage->getQuery()
      ->condition('type', 'article')
      ->condition('status', 1)
      ->sort('created', 'DESC')
      ->range(0, 5)
      ->accessCheck(TRUE);

    $nids = $query->execute();

    if (empty($nids)) {
      return [
        '#markup' => $this->t('No articles found.'),
      ];
    }

    $nodes = $node_storage->loadMultiple($nids);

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

  /**
   * {@inheritdoc}
   */
  public function getCacheMaxAge() {
    // Cache indefinitely; invalidation is handled via cache tags, mirroring
    // the D7 DRUPAL_CACHE_GLOBAL behavior (cached globally until content
    // changes).
    return Cache::PERMANENT;
  }

  /**
   * {@inheritdoc}
   */
  public function getCacheTags() {
    // Invalidate whenever any article node is created, updated, or deleted.
    return Cache::mergeTags(parent::getCacheTags(), ['node_list:article']);
  }

  /**
   * {@inheritdoc}
   */
  public function getCacheContexts() {
    // No per-user or per-request variation, matching the D7 global cache.
    return parent::getCacheContexts();
  }

}
