---
name: bug-hunt-areas-ship-date-adjustments
description: Bug hunt of the ship date adjustment screens, list quick edit and shared form (2026-12-06, #13953): the method compared as saved in the one-per-pair check; what read clean
---

## Which area was hunted?
- `view_ship_date_adjustments.php`, `add_`/`edit_ship_date_adjustment.php`, `includes/fn/ship_date_adjustment_list_edit.php`, `includes/forms/ship_date_adjustment_form.php`, read against `pg_order_complete_ship_dates()` (`includes/fn/order_completion.php`), the only checkout code that reads an adjustment.

## What did the hunt fix?
- `pg_ship_date_adjustment_form_taken()` bound the shipping method and id as strings: a post naming method "4.9" was compared as 4.9 with the integer column, matched no row of method 4, passed `…_method_exists()` ((int) 4) and was saved as 4, so one prefix and method pair had two adjustments and checkout applied whichever row came first. Now both are bound as `(int)`, as the save writes them (`tests/ship_date_adjustment_form_test.php`).

## What was read clean?
- The edit screen saves and deletes the checked `$id` (#6308); the quick edit writes only the posted, checked id and runs the screen's checks (three characters, days 1 to 999 either way, the method exists, one per pair) before `pg_store_ship_date_adjustment_save()`.
- The signed adjustment round trip (earlier is negative) on the screens, the list text, the quick edit box and the API.
- A delete leaves nothing behind: checkout reads the table at order completion; deleting a shipping method deletes its adjustments (`includes/fn/shipping_methods.php`).
- Checkout matches `mb_substr(zip_code, 0, 3)` against the stored prefix with the column's case-insensitive collation, the same one the taken check uses.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/ui/ship-date-adjustment-shared-form.md, docs/memory/ui/list-table-quick-edit-ship-date-adjustments.md
