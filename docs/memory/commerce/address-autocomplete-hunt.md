---
name: address-autocomplete-hunt
description: Bug hunt of address autocomplete (2026-12-17, PR #16113): İl written as İlçe, picks past a box's maxlength, a malformed provider field ending the list; what read clean
module: address_autocomplete
---

## What was fixed?
- A Turkish pick wrote the province into the İlçe (city) box when Mapbox's place was the region or Photon's free-text city tag was spelled another way than the state ("ISTANBUL" beside "İstanbul"). `pg_addr_boxes()` now drops a district equal to the İl (folded with `pg_addr_fold()`); the TR place pack has no district named as its province. Photon compares city and state folded, so the label names the province once.
- The form script set picked values past a box's maxlength (50), which only limits typing; the whole line was posted and cut by the VARCHAR(50) column on save (non-strict `sql_mode`), unseen. `put()` now cuts a value to the box's `maxLength`.
- A provider field that came as an array (Google `placeId`, `text.text`, `longText`, `shortText`; Mapbox `full_address`, `name`) raised a warning, which `address_suggest.php` turns into an error: the whole list answered empty. Fields are read through `pg_addr_string()` ('' for a non-scalar).
- A failed fill answered `suggestions` instead of `boxes`.

## What happens to the session while the provider is slow?
- `address_suggest.php` lets it go before the call (`pg_session_release()`) and `pg_addr_session_settle()` writes the list back: before #18279 the shopper's Continue waited up to 5 seconds for each suggestion still being asked for.
- Two questions can now be answered out of order, so the store carries `asked` and the list asked for last stays (`pg_addr_store_settle()`, pure; `tests/address_service_session_test.php`).

## What read clean?
- Endpoint: POST only (405), discarded body (413), single values, form token with `hash_equals()` (403) before the rate bucket, 429 with Retry-After; no provider text or key in an answer; `JSON_HEX_TAG`, the list drawn with `textContent`.
- Session store: replaced by each list (at most `PG_ADDR_SUGGESTIONS` ids), cleared by a pick; a fill takes only a stored id, and a Google id is checked again before it enters the path.
- Input clean-up (`pg_addr_text()`, `_country()`, `_lang()`), Photon host (https only), the settings card and the provider page (key never drawn back, messages escaped), page cache exclusion in `pg_page_cache_request_dirties()`.

## What was left?
- A list from an earlier query stays open while a later suggest fails; its ids are still in the session, so a pick of it still fills.
- Forms added to the page after load (no `address_1` box at DOMContentLoaded) are not hooked.

Related: docs/memory/commerce/address-autocomplete.md, docs/memory/commerce/address-autocomplete-mahalle.md
