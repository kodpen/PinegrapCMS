---
name: bug-hunt-areas-store-countries-states
description: Bug hunt of the country and state write path (includes/fn/store_regions.php) and its four screens: two faults fixed, what read clean
---

## What was the area?
- `includes/fn/store_regions.php` (the write path shared by `add_country.php`, `edit_country.php`, `add_state.php`, `edit_state.php`, the list quick edits and `POST /store/countries`, `POST /store/states`), the default switch, the clean-up on delete; the API handlers in `includes/api/resources/store_regions.php` were read, not changed.

## What was fixed?
- A country delete left its row in `market_countries` (Commerce › Markets, 2026.11.0): a market sold only to that country still looked set up and counted a country no one could pick. `pg_store_country_delete()` now deletes it, where the table exists. Test: `tests/store_regions_cleanup_test.php`.
- Edit Country and Edit State logged a delete with the name typed in the box (Delete skips the form's checks), not the deleted record's name; the state screens logged the untrimmed posted name on create and save. The delete line now names `$row['name']`, a save the trimmed stored name.

## What read clean?
- The default switch (one default, reset after the save), the state move (zones read before the write, the old country dropped from a zone left with none of its states, the transaction), the state delete, the zone sentences and the API's `zone_changes`, the code-taken and country checks on the screens and the API, the partial update of the API.
- No other table holds a country or state id: `states`, the four zone xrefs, `verified_shipping_addresses` and `market_countries` are all (grep of `countries.id` / `states.id` joins and the migrations).

## What was left as it is?
- `pg_store_country_delete()` runs without a transaction (the state writes have one): `verified_shipping_addresses` is MyISAM, so a rollback could not restore it anyway, and a failed delete can be run again.
- The countries that lose the default switch keep their Last Modified: only the saved country is stamped.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/api/api-store-country-state-writes.md
