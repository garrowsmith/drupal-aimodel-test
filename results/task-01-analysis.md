# Task 1 Trial Run Analysis
**Task:** Custom field formatter plugin — "Truncated Text" for string fields  
**Date:** 2026-07-30

---

## Outputs

### Tool A: Copilot CLI (default mode — GitHub-routed model)

**File written:** Yes — `TruncatedTextFormatter.php` created in working directory  
**Duration:** 12s

```php
// Annotation used:
/**
 * @FieldFormatter(
 *   id = "truncated_text",
 *   label = @Translation("Truncated Text"),
 *   field_types = { "string" }
 * )
 */
class TruncatedTextFormatter extends FormatterBase {
  const MAX_LENGTH = 150;
  public function viewElements(...) {
    // ... truncation with mb_strlen/mb_substr
    $elements[$delta] = ['#markup' => $value];  // <-- see issue below
  }
}
```

### Tool B: Claude Code (Acquia LiteLLM — Sonnet 4.6)

**File written:** No (output as text; would need explicit instruction to write file)  
**Duration:** ~30s

```php
// Annotation used (PHP 8 attribute syntax):
#[FieldFormatter(
  id: 'truncated_text',
  label: new TranslatableMarkup('Truncated Text'),
  description: new TranslatableMarkup('...'),
  field_types: ['string'],
)]
class TruncatedTextFormatter extends FormatterBase {
  private const MAX_LENGTH = 150;
  public function viewElements(...): array {
    // ... truncation with mb_strlen/mb_substr
    $elements[$delta] = ['#plain_text' => $value];  // <-- correct
  }
}
```

### Tool C: Copilot CLI (isolate mode — Acquia LiteLLM Sonnet 4.6)

**CONFOUND:** Copilot read the artifact from the default run and reproduced it rather than  
generating independently. Isolate mode must be run in a clean working directory.  
Result is not usable. Re-run required.

---

## Scoring

| Dimension | Copilot (default) | Claude Code |
|---|---|---|
| **Correctness** | 4/5 | 5/5 |
| **Platform specificity** | 3/5 | 4/5 |
| **Drupal idiom** | 3/5 | 5/5 |
| **Security** | 3/5 | 5/5 |
| **Iteration cost** | 5/5 (0 follow-ups) | 5/5 (0 follow-ups) |
| **Context awareness** | 3/5 | 3/5 |
| **Total** | **21/30** | **27/30** |

---

## Issue-by-issue breakdown

### Issue 1: `#markup` vs `#plain_text` — **Copilot miss**

Copilot used `['#markup' => $value]`.  
`#markup` renders the value as raw HTML — anything in the field value is output unescaped, creating an **XSS vulnerability** if a user-supplied string contains HTML tags.

The correct key for a plain text value is `#plain_text`, which Drupal's renderer will XSS-escape automatically.

Claude Code used `['#plain_text' => $value]` and explicitly called this out in its explanation.

This is the single most important difference — it's a security issue, not just style.

### Issue 2: Annotation syntax — `@FieldFormatter` vs `#[FieldFormatter]`

Copilot used the docblock annotation syntax (`@FieldFormatter`). This still works in Drupal 10 but is deprecated in favour of PHP 8 attribute syntax (`#[FieldFormatter]`) introduced in Drupal 10.2.

Claude Code used the current attribute syntax with `TranslatableMarkup`, which is the correct form for Drupal 10.2+. It also included the optional `description` key.

For a project on Drupal 10.2+: Copilot's output is functional but dated.  
For a project on Drupal 10.0–10.1: Both are fine.

### Issue 3: `const` visibility

Copilot: `const MAX_LENGTH = 150` (implicit public, acceptable but imprecise)  
Claude Code: `private const MAX_LENGTH = 150` (correct — constant is implementation detail, not part of public API)

Minor style point.

### Issue 4: Return type hint

Copilot: `public function viewElements(FieldItemListInterface $items, $langcode)` — no return type  
Claude Code: `public function viewElements(FieldItemListInterface $items, $langcode): array` — typed

Minor, but Claude Code follows modern PHP standards.

### Issue 5: File placement

Copilot: `my_module/src/Plugin/Field/FieldFormatter/` — generic placeholder module name  
Claude Code: `modules/custom/custom_formatters/src/Plugin/Field/FieldFormatter/` — more realistic path showing the full directory structure from repo root

Both are correct in principle.

### Issue 6: Agentic behaviour difference

Copilot **wrote the file to disk** without being asked (it interpreted "Provide the complete PHP class file" as an instruction to create it).  
Claude Code **returned the code as text** and explained where to place it.

This is a useful observation: Copilot's default is to act (write), Claude Code's default is to advise (respond). Both behaviours are reasonable; which is preferable depends on context.

---

## Summary

**Copilot** produced a working, structurally correct formatter in 12 seconds and wrote the file. However it used the deprecated annotation syntax and — critically — `#markup` instead of `#plain_text`, which is an XSS vulnerability on a string field.

**Claude Code** produced a security-correct, idiomatically modern formatter with full explanation of each decision. It identified and used `#plain_text`, current PHP 8 attribute syntax, and proper visibility modifiers. It did not write the file unprompted.

**Score: Claude Code 27/30, Copilot 21/30**

The gap is largely explained by the `#markup` security issue and the deprecated annotation syntax — both are things a Drupal code reviewer would flag and require fixing before merge. Claude Code's output would pass review as-is.

---

## Procedural notes for future runs

1. **Run isolate mode in a dedicated clean directory** — Copilot scans the working tree and will reuse existing artifacts from prior runs, contaminating results.
2. **Prompt Copilot with `--no-custom-instructions`** — prevents any `.github/copilot-instructions.md` in the project affecting results.
3. **Consider prompting Claude Code to write the file** — or consistently not prompting either tool to do so — so the agentic write behaviour is a controlled variable.
