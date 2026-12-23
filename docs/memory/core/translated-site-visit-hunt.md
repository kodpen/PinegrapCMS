---
name: translated-site-visit-hunt
description: Bug hunt of a whole visit in a site's second language (2026-12-22, #17905): script screens, mailed links, redirects, switcher send_to, installed texts; what read clean, what was left
module: translate, widgets_language, geo
---

## What was walked?
- On a sandbox at 1,440 px: an English site (Museum) in French, with switches to German; a Turkish site (Boutique) in English, its main pages at 390 px too. Every stored text was given a marked translation, so a text that fell back showed itself.
- Product, cart, refused coupon, checkout, receipt and its mail; contact form and its mails; a booking; calendar and event page; comments' watch button; sign-up, sign-in, account pages, sign-out, forgotten password; a missing, a private and a binned page.

## What was fixed? (tests/translated_site_visit_test.php)
- A screen a script draws (`registration_entrance.php`, `mfa.php`, `privacy_request.php`, `booking_manage.php`, `tickets.php`...) never passes `pg_tr_finalize()`: its form posted without `pg_lang` and the answer came in the site's language. `pg_secure_card()` / `pg_secure_cards()` pass their body through `pg_tr_script_screen()`.
- A redirect from one visitor script to another dropped the language; `pg_tr_redirect_rewrite()` adds it for `pg_tr_visitor_scripts()` only, never for a panel screen.
- Links in a visitor's mail (tickets, booking manage page, address, subscription and privacy confirmations) go through `pg_tr_script_url()`.
- Links on a page to a visitor's script (Track Your Shipment, an order's legal documents): `pg_tr_script_links()` in the page's last pass.
- The language switcher on a sign-in page kept `send_to=/fr/…`, so a visitor who chose German landed on the French page: `pg_sw_language_send_to()`.
- The tickets page names the product in the page's language.
- A Turkish site's country list in English kept some twenty Turkish names: `pg_geo_country_name_seeded()`.
- "Send me offers", the arrival dates and the shop's messages as the installer wrote them are swapped with `lang()` (`pg_tr_seed_text()`); a text the owner changed is not.

## How is a new visitor script kept in the language?
- Draw its body with `pg_secure_card()` or pass it through `pg_tr_script_screen()`, add its file name to `pg_tr_visitor_scripts()`, build a mailed link with `pg_tr_script_url()`.

## What read clean?
- Refusals, field errors, amounts and decimal signs, numeric dates, `lang`, canonical and hreflang, the switcher with a query, search results, 404 and 410 pages, the sign-in detour of a private page, the owner's own mails (site's language) beside the visitor's.
- An untranslated record or form text stays in the source language on purpose.

## What was left?
- Issues: #17918 the saved cart's link on the older cart and express order layouts (the widgets' is fixed), #17920 the event's long date, #17921 one watcher in the plural, #17922 services, shipping methods, events and mailing lists have no translation.
- A booking reminder is sent by the job in the site's language: `bookings` keeps no language (a column would be a schema question).
- Not walked: a paid order through a payment service, a booking's mails (the template has no mail profile), a posted comment, product options, the page cache's stored copies.

Related: docs/memory/core/translation-sign-in-redirects.md, docs/memory/commerce/payment-return-language.md
