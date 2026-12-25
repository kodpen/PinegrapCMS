---
name: workspace-ai-store-setting-writes
description: Pinegrap AI and Claude propose the store settings (shipping, zones, taxes, countries, arrival dates, currencies, rates): the store.* routes' checks and saves, what asks every time (PP4g)
module: store_currencies
---

## Which kinds are there?
- `includes/workspace/ai_store_setting_kinds.php`, joined to `ws_change_types()` through `ws_ai_store_kinds()`: shipping_method, shipping_zone, tax_zone, country, state, arrival_date, ship_date_adjustment, verified_address, referral_source, currency (create, update, delete) and exchange_rates (create with `refresh` true: the Update Exchange Rates run).
- Fields are named and limited as the create route's; `tests/workspace_ai_store_setting_kinds_test.php` holds both against the route table, so a parameter added to a `store.*` route needs its field here.
- A list is lines: a zone's states "TR:34", a zone's tax "GST: 5", a cut-off "12: 2026-12-20T14:00", a base rate tier "0: 1500" (minor units), an offered day "mon 14:00". `ws_ai_setting_params()` makes them the route's objects. A card shows ids by name, one that is gone by its number (`ws_ai_setting_ids()` reads them as the write does).

## How is a change checked and written?
- `ws_ai_setting_prepare()` calls the route's own `api_store_*_prepare()`. Outside an API request its `api_fail()` is caught (`ws_ai_setting_call()`, `api_send_capture()`), so the change is refused in the route's words.
- Written by the functions the routes and the screens write with (`pg_store_*_save()`, `pg_shipping_method_save()`, their deletes), which announce the same events. The base currency and one a market is priced in are not deleted (`api_store_currency_delete_refusal()`). The rate run is `pg_store_currency_rates_run()`.
- The writer makes the stored pages old itself (`ws_ai_setting_pages_old()`).
- A `_prepare()` function reads no `api_current_app()`: there is no application in a panel request. It takes the person's id.

## Which permissions?
- orders:read to read, store:write to change, as the routes; the store's right (`ecommerce`) for the person. The ids come from search_records (type = the kind).

## What asks every time?
- tax_zone, currency and exchange_rates: every field tier 3 and `ask_always`, so no leave and no channel agent's tier applies one.
- In every kind: a delete, an amount, a list (it reads back in its table's order, so an Undo cannot be sure of it), the "default" switch of a country or an arrival date (it comes off another record), a state's country (it leaves its zones), a shipping method's time window, live rate and label service.
- The rest (a name, a code, a sort order) may go under a leave: `ws_talk_leave_kinds()` classes the other eight kinds `may`; tax_zone, currency and exchange_rates `asks`.

## Related
- workspace-ai-store-attribute-offer.md, pinegrap-ai-store-writes.md, docs/memory/api/api-store-zone-writes.md, docs/memory/api/api-store-shipping-method-writes.md, docs/memory/api/api-store-currency-writes.md
