---
name: bug-hunt-areas-key-code-list-edit
description: Bug hunt of the All Key Codes list and its quick edit (2026-12-06): the two faults fixed, what was read clean and what was left
module: key_code_list_edit
---

## Which area was hunted?
- `view_key_codes.php` and `includes/fn/key_code_list_edit.php`, with the check and save they share with the key code screen (`includes/forms/key_code_form.php`). The coupons hunt (`bug-hunt-areas-coupons-discounts.md`) had read checkout's use of key codes, not this list.

## What did it fix?
- After a quick edit the answer carried no sort values, so the browser kept sorting a changed Expiration Date, Key Code, Enabled, Single-Use or Last Modified by the value the row was printed with until a reload. `pg_key_code_quick_saved()` now sends each redrawn cell's `data-pg-sort-value` as `sort`.
- The "same values write nothing" check compared Single-Use as posted ('' for off) with the stored 0, so it always saw a change: retyping a date in another order rewrote the key code, moved Last Modified and logged a change to the same value. `pg_key_code_quick_changed()` compares switches as 0/1, a never date as 0000-00-00 and notes with CR LF read as LF.

## What was read clean?
- The permission: the quick edit answers `pg_list_edit_request()` with `validate_ecommerce_access()`'s rule (role below User or `manage_ecommerce`) before the screen's own gate; the token is checked there.
- A code must stay unique among key codes (the edited one left out) and offers' own codes, compared with the column's collation; 50 characters by `mb_strlen()`, as the column counts.
- The expiration date opens in the site's date order and `pg_date_input_iso()` reads it back in both orders; blank is never.
- A key code deleted meanwhile answers "Record not found." before and after the write. A single-use code an order disabled meanwhile stays disabled: `enabled_was` is the stored flag, so the screen's save writes Enabled only when that is the field changed.
- Notes keep their lines (textarea parse, `nl2br(h())` in the cell).

## What was left, and why?
- A key code whose offer was deleted cannot be changed at all, Notes or Enabled included: the screen's check refuses it with "Sorry, we cannot find an offer…". The edit screen does the same; letting the list skip that check is a behaviour question, not a fault of the list.
- Never-expiring codes sort as the earliest Expiration Date (sort value 0): an ordering choice, not changed.

Related: docs/memory/ui/list-table-quick-edit-key-codes.md, docs/memory/workflow/bug-hunt.md
