---
name: bug-hunt-areas-countries-states-list-edit
description: Bug hunt of the All Countries and All States lists and their quick edit (2026-12-06): two label faults fixed, what read clean, what was left
module: country_list_edit, state_list_edit
---

## What was read?
- `includes/fn/country_list_edit.php`, `includes/fn/state_list_edit.php`, `view_countries.php`, `view_states.php`, against `includes/forms/country_form.php`, `state_form.php`, `includes/fn/store_regions.php`, `edit_country.php`, `edit_state.php` and `pg_list_edit_request()` / `pg_list_edit_parse()`.

## What was fixed?
- All Countries: a rename or a code change of one country left another country's Name cell stale. Two countries of one name carry their code (`pg_geo_label_disambiguate()`); renaming one away left the other showing "Georgia (US)", renaming one onto a shared name left the other without its code. `pg_country_quick_redrawn()` now sends every country whose label changed under `rows`, beside the one that lost the Default switch.
- All States: the Country cell showed the bare country name while the Country picker names two countries of one name with their code, so states of either country read the same and a pick of "Georgia (US)" came back as "Georgia". `pg_state_list_labelled()` takes the picker's label when the picker offers the country (list and quick edit answer).

## What read clean?
- Rights: the cell asks what `validate_ecommerce_access()` asks (role below User or `manage_ecommerce`), before the screen's own check; the token is checked.
- Checks: name and code trimmed, required and at most 50 characters; the country code not another country's; the state code not another state's in its country, asked again on a move; the country must exist; Extra Delivery Days whole and 0 or more, empty is 0.
- Writes: through `pg_store_country_save()` (one default) and `pg_store_state_save()` (a move leaves the zones, the notice names them); the same value again writes nothing; a row deleted before the edit answers `not_found`.

## What was left, and why?
- The same value again writes nothing, so "Default = Yes" on a country already marked default does not clear a second legacy default the way a save on Edit Country does. No supported path writes two defaults now; left.
- A row deleted in the same instant as the save (between the read and the write) is not caught; the window is one request.
- A state whose country is gone cannot be quick edited at all (the Country error comes first): the screen asks for a country first too (`ui/list-table-quick-edit-states.md`).
