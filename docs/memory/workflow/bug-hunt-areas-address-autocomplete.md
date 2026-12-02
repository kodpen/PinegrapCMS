---
name: bug-hunt-areas-address-autocomplete
description: Bug hunt of address autocomplete (coordinator 3, 2026-12-02): what was read, the four faults fixed (state match, stale state, İl in the İlçe box, stale list), what read clean, issue #12866
module: address_autocomplete
---

## What was the area, and what was read?
- Coordinator 3 (2026-12-02): `includes/fn/address_autocomplete.php`, the drivers `includes/geo/autocomplete/` (google_places, mapbox, photon), `address_suggest.php`, the card's save in `includes/settings/commerce.save.php` and the provider pages in `connections.php`.
- Also: `pg_ship_to_district_script()`, `pg_sa_state_script()`, the classic pages' `init_country()`, the place suggester's script and the verified address form, which the fill writes into.

## What was fixed?
- The panel's verified address form lists states by id; the fill matched the provider's state code against them, so Mapbox's "34" for İstanbul chose the state with id 34 (New Mexico on the Turkish install). Now the name is matched first and a code never on a `state_id` list; a dotless ı folds to i.
- A picked address whose state the list does not hold kept the state chosen before (a Kadıköy street under Ankara). Now the list is emptied; an answer with no state still leaves it.
- A Turkish answer with no district whose city is the province (Google's locality, Mapbox's place "İstanbul") wrote the İl into the İlçe box. Now the box keeps what was typed (`pg_addr_boxes()`, `pg_addr_fold()`).
- A pick or a box cut under three characters left the waiting request alive: its answer reopened the list over the filled boxes. Both now cancel it.
- Tests: `tests/address_autocomplete_test.php`; the fill runs in Node on a stand-in form (`addr_test_fill_run()`).

## What read clean?
- Endpoint: POST only, form token with `hash_equals`, rate bucket after the token, single values, every refusal as JSON, a thrown driver answers `ok:false`.
- The fill takes only an id this session was given; a Google id is checked before it enters the path; a pick clears the store; the provider switch is checked again before Place Details.
- Photon host: https only, a bad stored value falls back to the public one; the card's switch turns the others off and keeps keys; an empty key box keeps the stored key.
- The country goes first and the checkout's and classic pages' state lists switch on that change synchronously.

## Which issues were opened?
- #12866: a Turkish pick dropped the neighbourhood (mahalle); settled by the architect in PR #12908, `commerce/address-autocomplete-mahalle.md`.

Related: docs/memory/commerce/address-autocomplete.md, docs/memory/workflow/bug-hunt.md
