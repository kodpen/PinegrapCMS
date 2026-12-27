---
name: sign-up-by-link
description: While accounts are not disclosed a sign-up waits in email_confirmations until its e-mail's link: what is kept, the limits, the functions shared with a membership's activation
module: email_confirmation, link_request
---

## When does a sign-up wait for a link?
- While `pg_email_confirmation_on()`: the setting of `account-existence-doors.md` is on and the table `email_confirmations` is there. Otherwise the account opens at once, as before (#20801).
- `pg_member_register()` only checks the form; `pg_member_register_write()` writes (contact, account, answers, sign-in, staff notice, ad event). With the setting on the write runs from the link's page.

## What does the visitor see?
- "Check your e-mail to finish." on the page the form stood on, for every checked form. The address is looked up after the answer went out (`pg_sign_up_send()`), so the wait says nothing either.
- No password boxes: screen, widget, and a site's own layout (`pg_link_request_form_html()`). A ticked "Remember Me" is carried to the link's page.
- An address without an account gets two links, one with an account the note that somebody tried (`pg_email_confirmation_tried_text()`), one e-mail an hour an address (`ecmail` in `waf_rate`), membership sign-ups included.

## What does the table hold?
- `kind` (`sign_up`; `address`: `account-address-by-link.md`; `form_record`: `form-record-says-no-account.md`), `user_id` (0 for a sign-up), `email` folded as the sign-in compares it (utf8mb4_bin, so an accent counts), `data` (JSON: names, username, answers, contact fields, group, language, next page, the address as typed), the SHA-256 of both tokens. No password, IP address or browser.
- A request younger than an hour stays; a later one replaces it. Swept with each request and by `membership_job.php` (`pg_link_request_sweep()`).
- In the person's export and erasure by its address, and in the inventory ("Requests that wait for a link: 24 hours").

## Which limits hold?
- Every try counts: 20 an hour a visitor (`acc_new`), 10 an hour a typed address (`acc_adr`, `pg_visitor_typed_address_throttled()`), one refusal. The storefront API: its 5 an hour and the same `acc_adr`.

## What is shared with a membership's activation?
- `includes/fn/link_request.php`: token, state, row, claim, sweep, the password rows and their check, `pg_link_request_address_known()`, `pg_member_username_free()`. `pg_link_request_tables()` names the tables; a new table of this kind is added there.

## Can a username be an e-mail address?
- Not on a sign-up form, setting on or off (`pg_member_username_free()`); accounts that have one keep it.

The page behind the link and the consents: `sign-up-link-page.md`.

Related: docs/memory/core/sign-up-link-page.md, docs/memory/core/account-existence-doors.md, docs/memory/commerce/membership-by-member-number.md
