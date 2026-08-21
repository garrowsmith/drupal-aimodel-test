Created `TruncatedTextFormatter.php` (place under `my_module/src/Plugin/Field/FieldFormatter/`).

Key points:
- **Annotation**: `@FieldFormatter` with required keys `id`, `label`, and `field_types` (set to `string`).
- **Base class**: extends `FormatterBase` (sufficient since no custom settings form is needed).
- **Method**: implements `viewElements()`, iterating field items, truncating with `mb_substr` to 150 chars, and appending `…` only when `mb_strlen($value) > 150`.

Adjust the namespace (`my_module`) to match your actual module name.


---
Tool: Copilot CLI
Mode: default
Task: 1
Duration: 12s
Timestamp: 2026-07-30T19:59:57Z

### Artifact created by tool
File written to: results/copilot/default/artifacts/TruncatedTextFormatter.php
