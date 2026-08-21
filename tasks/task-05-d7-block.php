<?php

/**
 * @file
 * Task 5: Drupal 7 block implementation to be ported to Drupal 10.
 *
 * This is the source D7 code. The task is to port it to a proper D10 Plugin Block.
 */

/**
 * Implements hook_block_info().
 */
function my_module_block_info() {
  $blocks['recent_articles'] = array(
    'info' => t('Recent Articles'),
    'cache' => DRUPAL_CACHE_GLOBAL,
  );
  return $blocks;
}

/**
 * Implements hook_block_view().
 */
function my_module_block_view($delta = '') {
  $block = array();

  if ($delta == 'recent_articles') {
    $block['subject'] = t('Recent Articles');
    $block['content'] = my_module_get_recent_articles();
  }

  return $block;
}

/**
 * Returns a rendered list of the 5 most recent published article nodes.
 */
function my_module_get_recent_articles() {
  $query = db_select('node', 'n')
    ->fields('n', array('nid', 'title'))
    ->condition('n.type', 'article')
    ->condition('n.status', 1)
    ->orderBy('n.created', 'DESC')
    ->range(0, 5)
    ->execute();

  $items = array();
  foreach ($query as $row) {
    $items[] = l($row->title, 'node/' . $row->nid);
  }

  if (empty($items)) {
    return t('No articles found.');
  }

  return theme('item_list', array('items' => $items));
}
