---
name: ship-date-adjustments-hunt
description: Bug hunts of ship date adjustments (2026-12-18, two rounds): screens, quick edit, API, order completion; the days box on a phone fixed, what read clean, what was left
---

## What was the area, and what was read?
- Read (2026-12-18): `view_ship_date_adjustments.php`, `add_ship_date_adjustment.php`, `edit_ship_date_adjustment.php`, `includes/forms/ship_date_adjustment_form.php`, `includes/fn/ship_date_adjustment_list_edit.php`, `pg_store_ship_date_adjustment_save()` / `…_delete()`, the API checks in `includes/api/resources/store_lookups.php`.
- Where checkout applies one: `pg_order_complete_ship_dates()` and `pg_order_ship_date_adjusted()` in `includes/fn/order_completion.php`.
- Tests run: `ship_date_adjustment_form_test.php`, `ship_date_adjustment_list_edit_test.php` (all pass).

## What was fixed?
- First round: nothing; the screens, the quick edit and the API were already hardened by earlier PRs (#5562 whole days, #11065 listed fields, #13953 the method and id compared as whole numbers).
- Second round (`[iş] Bug hunt — ship date adjustments list and quick edit`): on a phone the quick edit's Adjustment box opened the numeric keypad, which has no minus key, so an earlier adjustment (negative days) could not be typed. The list table driver (`assets/js/pg_list_table_edit.js`) now gives an integer field whose `min` is below 0 the full keyboard; pinned in `tests/ship_date_adjustment_list_edit_test.php`.

## What read clean?
- Rights: all three screens call `validate_ecommerce_access()`; the quick edit admits role below 3 or Manage Commerce and is answered before the screen's own check, as JSON. CSRF: `validate_token_field()` on create, save and delete; the quick edit checks the token with `hash_equals()`.
- Checks agree in the screens, the quick edit and the API: 3 characters, an existing method, one adjustment per prefix and method pair (case-blind through the column's `_ci` collation), 1 to 999 days, earlier or later; the quick edit's signed box refuses 0.
- Escaping: list cells and pick lists go through `h()`; the Summary script reads the fields as text.
- Checkout: the adjustment applies only to a recipient whose requested arrival date is an active arrival date; the prefix is the first three characters of the trimmed zip code; the moved date is counted in calendar days by `strtotime()` (no DST or year-end slip) and never falls before the order date. MySQL's `NOW()` and PHP's `date()` share the site's zone (`init.php` sets `time_zone`).
- List (second round): the Adjustment text ("1 day later", "3 days earlier", `{suffix}` filled by `lang()`, Turkish and German keys present), the sort menu's server order and the browser sort by the signed `data-pg-sort-value`, search over the cells' text; the quick edit's text box counts the prefix in characters (`mb_strlen()`), as the screen does; the zip code of a recipient is trimmed by the checkout form (liveform) before its first three characters are compared.
- Deleting a shipping method deletes its adjustments (`includes/fn/shipping_methods.php`).

## What was left?
- An adjustment may move a ship date onto a Saturday, Sunday or an excluded transit date: the moved date is not re-counted over the method's days. Read as the behaviour the feature has always had, not changed without a decision.
- The prefix box says "(first 3 numbers)" though letters (UK, Canada) match as well.
- No issue was opened.

Related: docs/memory/ui/ship-date-adjustment-shared-form.md, docs/memory/ui/list-table-quick-edit-ship-date-adjustments.md, docs/memory/api/store-lookups-offers-api-hunt.md
