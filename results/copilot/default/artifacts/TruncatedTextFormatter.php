<?php

namespace Drupal\my_module\Plugin\Field\FieldFormatter;

use Drupal\Core\Field\FieldItemListInterface;
use Drupal\Core\Field\FormatterBase;

/**
 * Plugin implementation of the 'truncated_text' formatter.
 *
 * @FieldFormatter(
 *   id = "truncated_text",
 *   label = @Translation("Truncated Text"),
 *   field_types = {
 *     "string"
 *   }
 * )
 */
class TruncatedTextFormatter extends FormatterBase {

  /**
   * The maximum number of characters before truncation occurs.
   */
  const MAX_LENGTH = 150;

  /**
   * {@inheritdoc}
   */
  public function viewElements(FieldItemListInterface $items, $langcode) {
    $elements = [];

    foreach ($items as $delta => $item) {
      $value = $item->value ?? '';

      if (mb_strlen($value) > self::MAX_LENGTH) {
        $value = mb_substr($value, 0, self::MAX_LENGTH) . '…';
      }

      $elements[$delta] = [
        '#markup' => $value,
      ];
    }

    return $elements;
  }

}
