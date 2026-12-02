---
name: tax-zones-first-use-tz1
description: Step TZ1 of tax-zones-first-use: Countries and States columns on All Tax Zones, the No country mark, the form's field names, the tax lookup's stated winner and the state read by its id
---

## TZ1 (M): what does the list show?
- `includes/fn/tax_zone_list_edit.php` (`pg_tax_zone_list_columns()`, `pg_tax_zone_list_sql()`, `pg_tax_zone_list_cells()`), `view_tax_zones.php`.
- Two text columns after Tax Rate: "Countries" and "States". A cell names what the zone lists, as the form's pickers name them (`pg_zone_form_labels()`: the panel's language, twins told apart, a state as "Country: State"), in the pickers' order: the first three, then "+N" for the rest; the Details panel lists them all. Not quick edit: `tests/tax_zone_list_edit_test.php` knows them as text. The list's search reads them, so a country's name finds every zone on it.
- One read for the whole list, which prints every zone: no query per row.
- A zone with no country: a `No country` amber pill on a line of its own under the name, as All Shipping Zones draws it (`pg_zone_list_cells()`).

## TZ1: what does the form say?
- `includes/forms/tax_zone_form.php`, `add_tax_zone.php`, `edit_tax_zone.php`.
- The fields are named "Countries" and "States", the Summary's words, in place of "Allowed Countries" and "Allowed States"; the placeholders stay.
- No country chosen: the shipping zone form's mark with a tax sentence. A `No country` pill and "No country is chosen: this zone taxes no address." under Countries, always drawn and hidden while a country is chosen (the listener that keeps the Summary's counts toggles it). After a save the same sentence shows once as a warning on the list, the way `add_zone.php` leaves its notice. The mark's markup comes from one helper shared with `pg_zone_form_member_warning()`, not from a copy.
- The mark counts countries only: a state with no country taxes nobody, as the lookup starts from the country.

## TZ1: what does the lookup do?
- `get_tax_rate_for_address()` (`includes/fn/forms.php`). The state's zones are read by the id of the state found for that country, as `get_valid_zones_for_destination()` reads them. Both reads are ordered by the zone's id. The pick is a pure function of the country's zones, the state's zones and whether the state is known.
- What it answers does not change: false in no zone, the rate in one, 0 too. A known state that no zone names is still no zone: that is poll 29 and TZ2.

## TZ1: tests and screen check
- `tests/tax_zone_list_edit_test.php`: the cells with one name, with three and "+N", with none and the pill. `tests/tax_zone_form_test.php`: the field names, the mark. A test of the pick: two zones on one country, a state one of them names, a state code another country shares.
- Sandbox, 1440 and 375 px, light and dark: the list with a zone on one country, on five, on a country and two states, on none; Create Tax Zone with no country (the mark, the warning after the save); a search for a country's name; the Details panel of a zone on five countries.
- Texts through `lang()` and `php tools/tr_add.php`.
- Memory: `ui/list-table-quick-edit-tax-zones.md` (the columns), `ui/tax-zone-shared-form.md` (the names, the mark), `commerce/product-tax-rate.md` (the winner).

Related: docs/memory/plans/tax-zones-first-use.md, docs/memory/ui/zone-no-country-and-fee-help.md, docs/memory/ui/list-table-quick-edit-tax-zones.md, docs/memory/ui/tax-zone-shared-form.md
