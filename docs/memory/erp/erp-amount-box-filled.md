---
name: erp-amount-box-filled
description: How an ERP amount box is filled and read back: erp_money_input() with the site's separators, erp_kurus() takes a comma or a point; the Allocate boxes of a receipt.
---

## How is an amount box filled?
- `erp_money_input($kurus, $currency)` (`includes/erp/money.php`): the site's separators, no symbol, no minus; `erp_kurus($typed, $currency)` reads it back, and takes a decimal comma or a point.
- Never `number_format($kurus / 100, 2, '.', '')`: the Allocate boxes of a receipt or payment (`erp_receipt.php`) showed 1048.92 on a site that writes 1.048,92; what was saved was right (#21486, PR #21471).
- Pinned by `tests/erp_receipt_form_test.php` and `tests/three_decimal_currencies_test.php`.

Related: docs/memory/erp/erp-number-input-and-display.md
