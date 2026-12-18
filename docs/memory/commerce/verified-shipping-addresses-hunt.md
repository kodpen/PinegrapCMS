---
name: verified-shipping-addresses-hunt
description: Bug hunt of the verified shipping addresses (2026-12-06, #13927): what was read, the one fault fixed (a deleted state saved from Create/Edit), what read clean
---

## What was the area, and what was read?
- Read (2026-12-06): `view_verified_shipping_addresses.php`, `add_verified_shipping_address.php`, `edit_verified_shipping_address.php`, `includes/fn/verified_shipping_address_list_edit.php`, `includes/forms/verified_shipping_address_form.php`, `pg_store_verified_address_save()`, the API resource in `includes/api/resources/store_lookups.php`.
- Read only: the checkout's picker in `get_shipping_address_and_arrival.php` and its script in `frontend.src.js` (`software_change_verified_country()` … `software_use_verified_address()`).

## What was fixed?
- Create Verified Shipping Address and Edit Verified Shipping Address saved a state that no longer existed (deleted in another tab while the form was open, or an id typed by hand): the address got no state and no country, the checkout's picker never offered it and the list showed empty State and Country.
- Now `pg_verified_shipping_address_form_validate()` now marks State with "The chosen state no longer exists. Choose another state." (`pg_verified_shipping_address_form_state_known()`), as the API already refused it.

## What read clean?
- Quick edit: the row id comes from the request and is checked against the table; a change is the stored row plus one value, written by the screen's own save; the state is one of the offered options; text limits 50 like the columns.
- The list has no site column to leak: one install is one site. The state filter falls back to [All] for a state that is gone.
- Delete and save go to the posted id, checked before anything runs; array values count as not given; text is trimmed by the liveform, so spaces alone fail the required check.
- The checkout does not check an address against this list: the list is only a picker that fills the shipping fields (country first, then the state code), so no "verified only" rule exists to bypass.
- The API checks the state, the required fields and 50-character limits.

## What did the second read (2026-12-18) find?
- Nothing new: no change to the area since the first hunt. Read again: the checkout picker's data (`get_shipping_address_and_arrival.php`, every string through `escape_javascript()`, which also escapes `</`), and that deleting a country or a state deletes its states and verified addresses, so the picker's script never meets a state without a country.
- Left as designed: the picker's country list shows every country and its state list every state of it, then says no verified address exists for that state; "Use This Address" leaves the District field as it was.

## Which issues were opened?
- None.

Related: docs/memory/commerce/verified-shipping-address-screens.md, docs/memory/workflow/bug-hunt.md
