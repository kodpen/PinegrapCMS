---
name: cookie-consent-catalogue
description: Which cookies the cookie notice lists (pg_consent_catalogue()), the conditional rows, and what a new cookie needs
---

## Which cookies does the notice list?
- `pg_consent_catalogue($content)` (`includes/fn/consent.php`), category => rows of (name, written by the software, description):
  - necessary, always: the session cookie (`session_name()`), the sign-in cookie (`pg_sign_in_cookie_name()`), `software[remember_me]`, `software[device_type]`, `pg_consent`, `software[view_page_mode]` (written on every page for a signed-in user by `get_page.php` and `update_view_page_mode.php`, 10 years);
  - necessary, while `pg_lang_redirect_enabled()`: `pg_language` (`PG_LANGUAGE_COOKIE`, the language the redirect remembered, 1 year, HttpOnly);
  - necessary, while the page cache is on (`pg_page_cache_ttl() > 0`): `pg_nc` (`PG_PAGE_CACHE_MARKER`, browser session, marks a cart, sign-in or notice for a cache in front, `page-cache-gate.md`);
  - necessary, while `wishlist_items` exists (`pg_wishlist_ready()`): `pg_wishlist` (`PG_WISHLIST_COOKIE`, a visitor's favourites before signing in, set on the first saved product, 1 year, HttpOnly; `commerce/wishlist.md`);
  - necessary, while the shop is on: `pg_cart` (`PG_CART_SAVED_COOKIE`, the visitor's cart, set when something is put into it, 30 days, HttpOnly; `commerce/cart-comes-back.md`);
  - necessary, while the Data site access step ran (`pg_data_site_ready()`): `pg_data` (`PG_DATA_ROWS_COOKIE`, 64 random hex, browser session, HttpOnly, Lax; set by `data_rows.php`'s `start` for a visitor not signed in and binds the table token to that browser; `workspace/data-site-rows.md`);
  - analytics with `VISITOR_TRACKING`: `software[number_of_visits]`, `software[tracking_code]`, `lsid`; with Google Analytics `_ga, _ga_*` while the page prints the tag (`pg_ga_tag_prints()`: on, with an ID `pg_ga_tag_id()` takes; a `GTM-` ID prints none);
  - marketing with tracking and the affiliate program: `software[affiliate_code]`;
  - marketing with tracking while the journey tables exist (`pg_lead_ready()`): `pg_lead` (`PG_LEAD_COOKIE`, the visitor journey's browser key, 13 months, only with the marketing yes; in `pg_consent_revoke_names()`; `visitors/lead-journey-store.md`);
  - marketing while Auto Dialogs are on (`AUTO_DIALOGS`): `pg_popup, software[auto_dialog_*]` (`pg_consent_popup_row()`): the pop-ups' one cookie and the per-row ones before it, both in `pg_consent_revoke_names()` (PR #9852, `auto-dialog-browser-dialog.md`);
  - necessary, while `CAPTCHA` is on with a provider: "Cloudflare Turnstile" or "hCaptcha" as a service (not held: a form cannot be sent without it, `waf/form-captcha-providers.md`);
  - marketing, on a page with the "Map of places" block while "Maps" is on: the map's tile service ("OpenStreetMap" or the tile host), not a cookie (`designer/designer-blocks-map.md`);
  - every script and player (`cookie-consent-marked-players.md`) the page holds with `data-pg-consent` (`pg_consent_page_services()`), as a service of the site.
- Before PR #1090 (issue #768) `software[view_page_mode]` and `pg_language` were written but not listed.

## What does a new cookie need?
- A row here and its description in `pg_consent_ui_keys()` (the Translations screen's "Cookie window" group; `test_consent_ui_keys_match_the_notice` compares the list with the file's `lang()` keys) and its Turkish text through `php tools/tr_add.php`. An optional cookie is written with `pg_consent_setcookie()` and goes into `pg_consent_revoke_names()` too.
- Panel-only cookies (ERP profit choice `pg_erp_profit_orders`, the Workspace guest `pg_ws_guest`) are not on visitor pages and not listed.
- Tests: `test_consent_catalogue_lists_the_view_mode_and_language_cookies`, `test_consent_catalogue_lists_the_page_cache_marker`, `test_consent_lists_and_revokes_the_pop_up_cookies` (`tests/consent_test.php`).
