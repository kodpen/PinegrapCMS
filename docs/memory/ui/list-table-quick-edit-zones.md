---
name: list-table-quick-edit-zones
description: All Shipping Zones list (zone_list_edit.php): Countries and States columns, quick edit of the name and the four rates through the zone screen's checks and save
module: zone_list_edit
---

## Which cells change?
- Every list value `edit_zone.php` changes (`pg_zone_quick_edit_columns()`): Name (required, 50 characters, the screen's input limit) and Base, Primary Weight, Secondary Weight and Item Rate (money; blank is 0). Text: Countries, States (several choices, changed on the screen) and Last Modified. `tests/zone_list_edit_test.php` fails for a new column that is neither.

## What do Countries and States show?
- Since TZ3 (2026-12): two text columns after Item Rate, drawn as on All Tax Zones by the same helpers in `includes/forms/zone_form.php`: `pg_zone_list_read_places('shipping')` (four reads for the whole list, before the row loop), `pg_zone_list_places()`, `pg_zone_list_place_cell()` (first three names, "+N", the whole list for the Details panel, the search and the sort). Before, a zone's places were seen only by opening it.
- A quick edit's answer leaves them as drawn (`pg_zone_quick_saved()`): the row read again does not carry them and a quick edit never changes them.
- A zone with no country, a state or not: the `No country` pill under the name (`zone-no-country-and-fee-help.md`).

## How is a change checked and written?
- The screen's checks: `pg_zone_form_name_error()` and `pg_zone_form_rate_errors()` (an amount of 0 or more, at most `PG_ZONE_FORM_RATE_MAX`); a stored blank name refuses every change until the zone is named.
- `pg_zone_quick_update()` writes through the screen's `pg_store_zone_save()` with the zone's own country and state links read back (so `zone.updated` is announced) and logs "shipping zone (…) was modified". Only the edited rate is read from text (`pg_zone_form_rate()`); the others go back in stored minor units (`pg_zone_quick_write()`), never through an amount format.
- Rights: the screen's (`validate_ecommerce_access()`); `view_zones.php` answers `pg_list_edit_request()` before its own access check, so a refusal is JSON. The answer is the row read again (`pg_zone_list_sql($id)`, `pg_zone_list_cells()`), every cell but Countries and States.

Related: docs/memory/ui/list-table-quick-edit-values.md, docs/memory/ui/list-table-settings-lists.md
