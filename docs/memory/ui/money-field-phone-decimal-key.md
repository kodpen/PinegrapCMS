---
name: money-field-phone-decimal-key
description: A price typed with the phone's own decimal key into a panel money box: 24,90 on an English panel is 24.90, not 2,490.00; pgMoneySeparator in backend.src.js, when it settles, what stays grouped
module: ecommerce
---

## Why did 24,90 become 2,490.00?
- A phone's decimal keypad has one separator key, that of the phone's region, whatever the panel's language is. The currency mask passes over the thousands separator (`money-field-input-mask.md`), so `24,90` on an English panel, and `24.90` on a Turkish one, was a price a hundred times higher, saved without a word. The server never saw the comma.

## How is it read now?
- `pgMoneySeparator` (`backend.src.js`, before the mask's aliases) notes the digits typed on both sides of a thousands separator, through the `currency` alias' `preValidation`, so a hardware key and a phone's text input both count.
- The figure is settled when the box is left, when something else is pressed (an iPhone keeps the focus in the box while Save is tapped), on Return and when the form is sent; then `input` and `change` are sent again.
- The rule is `pg_parse_amount()`'s: a single separator is the decimal point unless three digits make it a thousands group. `12,500` and `1,234,56` stay grouped, `0,05` is 0.05. Digits deleted past the separator end the note.
- While it is typed the box still shows the mask's reading (`2,490.00`); it changes on leaving.

Tests: `tests/money_mask_typed_test.php`.

Related: docs/memory/ui/money-field-input-mask.md, docs/memory/ui/decimal-boxes-are-text.md
