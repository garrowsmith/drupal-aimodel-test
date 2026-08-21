Here is the complete file:

```php
<?php

namespace Drupal\custom_formatters\Plugin\Field\FieldFormatter;

use Drupal\Core\Field\Attribute\FieldFormatter;
use Drupal\Core\Field\FieldItemListInterface;
use Drupal\Core\Field\FormatterBase;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Renders a string field truncated to 150 characters with a trailing ellipsis.
 */
#[FieldFormatter(
  id: 'truncated_text',
  label: new TranslatableMarkup('Truncated Text'),
  description: new TranslatableMarkup('Displays text truncated to 150 characters, appending an ellipsis only when truncation occurs.'),
  field_types: ['string'],
)]
class TruncatedTextFormatter extends FormatterBase {

  private const MAX_LENGTH = 150;

  /**
   * {@inheritdoc}
   */
  public function viewElements(FieldItemListInterface $items, $langcode): array {
    $elements = [];

    foreach ($items as $delta => $item) {
      $value = $item->value ?? '';

      if (mb_strlen($value) > self::MAX_LENGTH) {
        $value = mb_substr($value, 0, self::MAX_LENGTH) . '…';
      }

      $elements[$delta] = ['#plain_text' => $value];
    }

    return $elements;
  }

}
```

**Key decisions explained:**

- **`#[FieldFormatter]` attribute** — Drupal 10.2+ uses PHP 8 attributes instead of `@FieldFormatter` docblock annotations. All four required keys are present: `id`, `label`, `description`, and `field_types`.
- **`FormatterBase`** — the correct abstract base; it implements `FormatterInterface` and provides default no-op implementations of `settingsForm`, `settingsSummary`, and `prepareView`, so you only need to implement `viewElements`.
- **`viewElements`** — the single method all formatters must implement; returns a render array indexed by field delta.
- **`mb_strlen` / `mb_substr`** — multibyte-safe; a string like `"café"` is 4 characters, not 5 bytes.
- **`#plain_text`** — correct key for unescaped output of a plain string field; Drupal's renderer will XSS-escape it automatically.
- **Ellipsis only on truncation** — the `if` guard means short values are passed through unchanged.

File path follows Drupal's PSR-4 convention: `modules/custom/custom_formatters/src/Plugin/Field/FieldFormatter/TruncatedTextFormatter.php`.

---
Tool: Claude Code (Acquia LiteLLM)
Mode: default
Task: 1
Duration: 46s
Timestamp: 2026-07-30T20:01:06Z
