---
name: bug-hunt-areas-ecommerce-settings-rows
description: Bug hunt of Site Settings › Ecommerce folded rows (2026-12-06): what was read, the faults fixed, what read clean
module: commerce_settings_fold
---

## What was the area?
- `includes/fn/commerce_settings_fold.php` and the Ecommerce pane it builds (`includes/settings/commerce.php`, its save `commerce.save.php`), with `tests/settings_commerce_fold_test.php`.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/ui/settings-ecommerce.md
