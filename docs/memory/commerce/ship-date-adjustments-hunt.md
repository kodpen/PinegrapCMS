---
name: ship-date-adjustments-hunt
description: Bug hunt of ship date adjustments (2026-12-18): screens, quick edit, API and where order completion applies them; nothing fixed, what read clean, what was left
---

## What was the area, and what was read?
- Read (2026-12-18): `view_ship_date_adjustments.php`, `add_ship_date_adjustment.php`, `edit_ship_date_adjustment.php`, `includes/forms/ship_date_adjustment_form.php`, `includes/fn/ship_date_adjustment_list_edit.php`, `pg_store_ship_date_adjustment_save()` / `…_delete()`, the API checks in `includes/api/resources/store_lookups.php`.
- Where checkout applies one: `pg_order_complete_ship_dates()` and `pg_order_ship_date_adjusted()` in `includes/fn/order_completion.php`.
- Tests run: `ship_date_adjustment_form_test.php`, `ship_date_adjustment_list_edit_test.php` (all pass).

## What was fixed?
- Nothing: the screens, the quick edit and the API were already hardened by earlier PRs (#5562 whole days, #11065 listed fields, #13953 the method and id compared as whole numbers).

## What read clean?
- Rights: all three screens call `validate_ecommerce_access()`; the quick edit admits role below 3 or Manage Commerce and is answered before the screen's own check, as JSON. CSRF: `validate_token_field()` on create, save and delete; the quick edit checks the token with `hash_equals()`.
- Checks agree in the screens, the quick edit and the API: 3 characters, an existing method, one adjustment per prefix and method pair (case-blind through the column's `_ci` collation), 1 to 999 days, earlier or later; the quick edit's signed box refuses 0.
- Escaping: list cells and pick lists go through `h()`; the Summary script reads the fields as text.
- Checkout: the adjustment applies only to a recipient whose requested arrival date is an active arrival date; the prefix is the first three characters of the trimmed zip code; the moved date is counted in calendar days by `strtotime()` (no DST or year-end slip) and never falls before the order date. MySQL's `NOW()` and PHP's `date()` share the site's zone (`init.php` sets `time_zone`).
- Deleting a shipping method deletes its adjustments (`includes/fn/shipping_methods.php`).

## What was left?
- An adjustment may move a ship date onto a Saturday, Sunday or an excluded transit date: the moved date is not re-counted over the method's days. Read as the behaviour the feature has always had, not changed without a decision.
- The prefix box says "(first 3 numbers)" though letters (UK, Canada) match as well.
- No issue was opened.

Related: docs/memory/ui/ship-date-adjustment-shared-form.md, docs/memory/ui/list-table-quick-edit-ship-date-adjustments.md, docs/memory/api/store-lookups-offers-api-hunt.md
