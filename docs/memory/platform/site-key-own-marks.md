---
name: site-key-own-marks
description: Which signed marks need an encryption key of the site's own (pg_encryption_key_own), which take the key as it is (pg_encryption_key_now), and how stored link hashes follow a first key
module: encryption_key
---

## Which marks need a key of the site's own?
- A mark that opens an account, a customer's data or a file: made and checked only with `pg_encryption_key_own()` (`includes/fn/encryption_key.php`). '' from it means neither made nor accepted, and the screen says the thing is not available.
- Among them: the set password link, storefront customer sessions, booking and waiting number links, volunteer, juror, feedback, support, prototype and launch summary links, the e-mail preferences and subscription card links, data site rows, assistant job tokens.
- A new link of this kind asks `pg_encryption_key_own()`, never the constant.

## Which take the key as it is?
- A mark that opens nothing: counters, share card addresses, form fill time, an idempotency hash. Certificates and event tickets go on being made and checked with `pg_encryption_key_now()`; the Encryption key card says what a reset ends.

## What about links kept as a hash?
- `bookings.manage_token`, `waiting_tickets.token_hash`, `volunteers.link_hash`, `application_reviewers.token_hash`, a signed `user.token` and the launch summary's link are checked by their stored hash alone; a booking's by that hash and the key (`commerce/booking-link-lasts.md`).
- `pg_encryption_key_links_remake($old, $new)` makes those hashes under the new key for a first key and for every reset (`encryption-key-reset-links.md` has the order); the link the site writes again (a reminder, My Account) then opens. Running it twice gives the same. A new kind goes into `pg_encryption_key_link_kinds()`.
- A unique hash column is emptied with NULL, the others with ''.
- A random "Forgot password" token does not come from the key and stays.

## A module is missing on a screen?
- `pg_set_password_no_way_in_html()` loads `includes/fn/mail_settings.php` itself: `functions.php` does not.

## How is it tested?
- `tests/encryption_key_first_test.php` (`…_marks_that_open_ask_for_an_own_key`, `…_links_are_made_with_the_new_key`).

Related: docs/memory/platform/site-key-at-the-update.md, docs/memory/core/admin-new-account-email-link.md
