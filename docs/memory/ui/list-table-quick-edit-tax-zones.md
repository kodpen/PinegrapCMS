---
name: list-table-quick-edit-tax-zones
description: All Tax Zones list (tax_zone_list_edit.php): Countries and States columns, the No country pill, quick edit of the name and the rate through the tax zone screen's checks and save
module: tax_zone_list_edit
---

## Which cells change?
- Every list value `edit_tax_zone.php` changes (`pg_tax_zone_quick_edit_columns()`): Name (required, 50 characters) and Tax Rate. Text: Countries, States (several choices, changed on the screen) and Last Modified. `tests/tax_zone_list_edit_test.php` fails for a new column that is neither.

## What do Countries and States show?
- Since #12948's PR (2026-12): two text columns after Tax Rate. A cell names what the zone lists as the form's pickers name them (`pg_zone_form_labels()`: the panel's language, twins told apart, a state as "Country: State"), in the pickers' order: the first three, then "+N" (`pg_zone_list_place_cell()` in `includes/forms/zone_form.php`, shared with All Shipping Zones). Before, a zone's places were seen only by opening it, so two zones on one country went unnoticed.
- The cell also holds the whole list in `.pg-list-table-all`, hidden in the row and shown by the Details panel instead of the short form (`backend.src.css`); the list's search reads it, so a country's name finds every zone on it. The cell sorts by the whole list.
- One read for the whole list (`pg_zone_list_read_places('tax')`: countries, states and the two link tables, four queries), never one per row.
- A zone with no country: a `No country` amber pill on a line of its own under the name (`pg_zone_no_country_pill()`, shared with All Shipping Zones; `pg_tax_zone_list_sql()` reads `country_count`). The name cell sorts by the name.
- Before, the list had no quick edit.

## How does the rate open and how is it read?
- It opens trimmed to its decimals (`format_tax_rate()`, 18.500 -> 18.5) in the panel's decimal separator (`pg_tax_zone_quick_value()`). The write reads it with `parse_tax_rate()` like the screen: a comma is a decimal point; an unreadable value or one above 100 is refused with the screen's message.
- A zone with named taxes shows them under its rate ("GST 5%, QST 9.975%", read once for the list) and has no rate field: the rate is their sum. Sent all the same, it is refused (`commerce/tax-named-parts-zone.md`).

## Who may change them, and how is a change written?
- The screen's rights (`validate_ecommerce_access()`: role below 3 or manage commerce); `view_tax_zones.php` answers `pg_list_edit_request()` before its own access check, so a refusal is JSON.
- `pg_tax_zone_quick_change()` (pure) applies the form's checks (`pg_tax_zone_form_name_error()`, `parse_tax_rate()`) to the stored zone with the one change; `pg_tax_zone_quick_update()` reads the zone's country and state links and writes through `pg_store_tax_zone_save()` (stamp, `tax_zone.updated`), so the links are written back unchanged, then logs like the screen.
- The answer redraws the name, the rate (with its sort value) and Last Modified (`pg_tax_zone_quick_saved()`).

Related: docs/memory/ui/list-table-quick-edit-values.md, docs/memory/ui/list-table-quick-edit.md
