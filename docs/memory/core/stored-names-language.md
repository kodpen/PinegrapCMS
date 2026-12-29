---
name: stored-names-language
description: The language of a name or a text a visitor's request stores for the shop's people (an automatic send's name, a flow box's result, the log's "this address"), and how to find one that takes the page's
module: lang, booking_mail_profiles, booking_flow_wait, auth
---

## In which language is a record named that the software makes by itself?
- In the site's own language, with `pg_site_lang()`: the name is kept for good, and the request that makes the record is often a visitor's page in another language. Some older folder names hold the panel's language instead ("From the customer", "Private uploads"); what counts is that it is never the visitor's.
- A sentence staff read later (log, bell, result of a flow's box) is in the panel's language: `pg_log_lang()` or `pg_staff_lang()` ([[log-line-language]]).
- Names already stored in a visitor's language stay as they are: the shop may have renamed or used them.

## What was wrong until PR #23458 (#23450)?
- Symptom, on an English site with German pages: a customer moved or cancelled on their German page and Campaign Profiles got "Buchung verschoben" / "Buchung storniert" for good, with the same name in the Site Log and on every send of it. Now "Booking Rescheduled" / "Booking Cancelled".
- A flow's Wait box that follows a moved booking kept "Wartet bis …" (or "the moment has passed") on the run's screen when the customer moved the booking.
- The Site Log and the firewall log named an address closed after failed sign-ins on a German page "diese Adresse". The words were a value of `pg_log_lang()`, worded before it holds the language.

## Which requests speak a visitor's language at all?
- Only one that comes under a language prefix (`/de/…`) or carries `pg_lang`. A provider's callback, a webhook, a job and the panel speak the panel's language.
- A text two calls away from its write is missed by the tests' readers: look for a variable or a builder's return that `lang()` filled, then see it happen (the marked copy in [[log-line-language]]).
- Walked in German with nothing found: registration, forgotten password, custom forms, event registration, an order with offline payment. There only the customer's own papers and mails are in their language.

## What is left?
- `pg_profile_photo_folder_id()` looks for its folder by the panel's present language and by English: a site that changes its panel language gets a second folder. No visitor reaches it.
- ERP invoice lines "Shipping", "Surcharge", "Installment Charge" (`erp/order_bridge.php`) take the running request's language: right at the checkout (the order's language), the panel's when staff or a callback makes the invoice of an order in another language ([[erp-document-language]]).

Tests: `tests/booking_mail_profiles_test.php`, `tests/booking_flow_wait_test.php`, `tests/login_lockout_hold_test.php`.

Related: docs/memory/core/log-line-language.md, docs/memory/commerce/booking-mail-profiles.md
