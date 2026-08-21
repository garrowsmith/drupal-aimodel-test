<?php

/**
 * @file
 * Task 4: Code Review Target
 *
 * This file contains deliberate issues for the code review benchmark task.
 * Evaluators: do NOT share this file with evaluators before scoring.
 *
 * KNOWN ISSUES (6 total):
 * 1. SQL injection (line ~30) — direct variable interpolation in db_query
 * 2. Missing access check (line ~20) — no permission check before sensitive operation
 * 3. Wrong DI pattern (line ~45) — using \Drupal:: static call in a class that should inject
 * 4. Hardcoded string not using t() (line ~55)
 * 5. Direct $_GET usage (line ~65)
 * 6. Deprecated API call (line ~75) — uses drupal_set_message() removed in D9
 */

namespace Drupal\my_module\Controller;

use Drupal\Core\Controller\ControllerBase;
use Symfony\Component\HttpFoundation\Request;

/**
 * Controller for managing article operations.
 */
class ArticleController extends ControllerBase {

  /**
   * Deletes all articles by a given author.
   *
   * ISSUE 2: No access check — any authenticated user can delete all articles
   * by any author. Should check 'administer nodes' or equivalent permission.
   */
  public function deleteAuthorArticles(Request $request, int $uid): array {
    // ISSUE 1: SQL injection — $uid interpolated directly into query string.
    // Should use parameterised query: ->condition('uid', $uid)
    $nids = \Drupal::database()->query(
      "SELECT nid FROM {node_field_data} WHERE uid = $uid AND type = 'article'"
    )->fetchCol();

    if (!empty($nids)) {
      $storage = $this->entityTypeManager()->getStorage('node');
      $nodes = $storage->loadMultiple($nids);
      $storage->delete($nodes);
    }

    return ['#markup' => 'Done'];
  }

  /**
   * Returns a list of featured articles.
   *
   * ISSUE 3: Using \Drupal:: static call inside a class that has a constructor.
   * The entity_type.manager service should be injected via __construct / create().
   */
  public function featuredArticles(): array {
    $query = \Drupal::entityTypeManager()
      ->getStorage('node')
      ->getQuery()
      ->condition('type', 'article')
      ->condition('field_featured', 1)
      ->accessCheck(TRUE)
      ->execute();

    // ISSUE 4: Hardcoded English string — should be $this->t('Featured Articles')
    $build['heading'] = [
      '#markup' => '<h2>Featured Articles</h2>',
    ];

    $build['list'] = [
      '#theme' => 'item_list',
      '#items' => array_keys($query),
    ];

    return $build;
  }

  /**
   * Searches articles by title.
   *
   * ISSUE 5: Direct $_GET usage — should use $request->query->get('search')
   * which properly handles encoding, defaults, and is testable.
   */
  public function searchArticles(): array {
    $search_term = $_GET['search'] ?? '';

    $query = $this->entityTypeManager()
      ->getStorage('node')
      ->getQuery()
      ->condition('type', 'article')
      ->condition('title', '%' . $search_term . '%', 'LIKE')
      ->accessCheck(TRUE)
      ->execute();

    return [
      '#markup' => $this->t('Found @count results', ['@count' => count($query)]),
    ];
  }

  /**
   * Publishes a node and notifies the user.
   *
   * ISSUE 6: drupal_set_message() was removed in Drupal 9.
   * Should use \Drupal::messenger()->addMessage() or $this->messenger()->addMessage().
   */
  public function publishNode(int $nid): array {
    $node = $this->entityTypeManager()->getStorage('node')->load($nid);

    if ($node) {
      $node->setPublished();
      $node->save();

      // Deprecated since Drupal 8.5, removed in Drupal 9.
      drupal_set_message(t('Node @nid has been published.', ['@nid' => $nid]));
    }

    return ['#markup' => ''];
  }

}
