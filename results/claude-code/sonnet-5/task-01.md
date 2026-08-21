Field formatter plugin, truncate 150 char, ellipsis only if cut. Module name assume `my_module` — swap if need.

```php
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
   * {@inheritdoc}
   */
  public function viewElements(FieldItemListInterface $items, $langcode) {
    $elements = [];
    $limit = 150;

    foreach ($items as $delta => $item) {
      $value = $item->value;
      if (mb_strlen($value) > $limit) {
        $value = mb_substr($value, 0, $limit) . '…';
      }

      $elements[$delta] = [
        '#plain_text' => $value,
      ];
    }

    return $elements;
  }

}
```

Key point: `viewElements()` only method need override — base handle cache/access. `#plain_text` auto-escape, avoid XSS. Ellipsis add only when `mb_strlen` exceed 150 — no trailing dots on short text.

---
Tool: Claude Code (Sonnet 5)
Task: 1
Model: anthropic.claude-sonnet-5
