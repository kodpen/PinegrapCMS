---
name: bug-hunt-areas-gift-card-list-edit
description: Bug hunt of the All Gift Cards list quick edit (2026-12-06): the Site Log code, the notes guard, the balance typed again; what was read clean
---

## What was looked at?
- `includes/fn/gift_card_list_edit.php`, `view_gift_cards.php`, and what they share with the gift card screen: `pg_gift_card_form_check()`, `pg_gift_card_form_write()` and its result in `includes/forms/gift_card_form.php`; the driver's post of `was`, its undo and its apply to the selection (`assets/js/pg_list_table_edit.js`).

## What was fixed?
- The Site Log line of a list edit named the card by its full, spendable code; now `pg_gift_card_quick_log_line()` masks it with `pg_gift_card_log_code()` (`commerce/gift-card-code-in-site-log.md`).
- A notes edit was written over the notes the endpoint read itself, so a line a cancelled order added after the list was drawn was lost; now over the ones the cell opened with (`pg_gift_card_quick_notes_was()`), refused as `changed` otherwise.
- The balance a cell showed, typed again after an order spent part of the card (12,5 for 12,50), logged a balance change that was never written and stamped Last Modified; `pg_gift_card_quick_changes()` compares with `balance_was`.

## What was read clean?
- The balance guard (`was` read into `balance_was`, refusal without one), the ceiling and the 0-or-above check, the date check and blank for never, store credit as text in the cell and the write, the access callback (role below User or `manage_ecommerce`, as `validate_ecommerce_access()`), the answer redrawing the code's colour, a card deleted before the edit (`not_found`), the CSV export and the balance totals.

## What was left?
- A card deleted between the endpoint's read and its write answers "The value could not be saved." rather than not found: a window of milliseconds, left alone.

Related: docs/memory/ui/list-table-quick-edit-gift-cards.md, docs/memory/workflow/bug-hunt.md
