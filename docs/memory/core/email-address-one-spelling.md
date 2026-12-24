---
name: email-address-one-spelling
description: An e-mail address with a domain in letters that are not Latin (info@例え.jp) is accepted and stored in its xn-- form: the one function of every save, lookup and comparison, what it refuses, the doors
module: pasted_address, mail_bounces, signin, auth
---

## In which spelling is an address stored?
- With its domain in the xn-- form (`info@xn--r8jz45g.jp`), shown so too. Architect (2026-12-24): one normaliser before a save, a lookup, a comparison and the uniqueness check; without intl refused as before; the part before the @ stays Latin.
- Before, info@例え.jp was refused everywhere unless the browser's e-mail box had turned it into xn--.

## Which function do I call?
- `pg_email_one_spelling($address)` (`includes/authentication.php`, as `get_file.php` needs it): a Latin address, or a text that is not one address, comes back byte for byte. Typed text: `pg_email_address_pasted()`, which calls it; a list: `pg_email_list_spelling()`.
- A lookup: `pg_email_address_sql($column, $address)`, also for `user_username`, never `user_email = '…'`; several addresses: `pg_email_addresses_sql($column, $addresses)`. Both find an old row in letters and compare every address exactly, a Latin one too ([[social-sign-in-address-match]]). `tests/address_compared_exactly_test.php` fails on a lookup beside them.
- Every spelling of some addresses, for a text search: `pg_email_spellings()`.
- A comparison: `pg_email_address_matches()`. A search box: `pg_list_search_where()` does it; a hand-written LIKE adds `pg_email_search_or_sql()`.
- `validate_email_address()` still refuses letters: a door that forgets the one spelling refuses the address, it never stores a second spelling.

## Which rules does it follow?
- Those PHPMailer sends with: UTS #46, nontransitional, STD3, bidi and joiner checks. ß is not ss, ς is not σ, a Cyrillic а is not a: other domains stay other addresses.
- Left as written, so refused: ẞ (ss or ß by the ICU version) and İ (an i with a dot of its own). In a typed address İ is an I first, as before.
- A zero width joiner inside a Persian or Indic domain is a letter and kept; `pg_email_address_pasted()` dropped it, which named another domain.
- The letters of an xn-- domain are read only when they lead back to it (`pg_email_domain_spellings()`): `xn--abc-.jp` is never abc.jp.
- Lengths are checked on the xn-- form.

## Where does it come in?
- Every posted form through `liveform` (`pasted_value()`), a user name that is an address too; the settings screens through `post_value()`; the API and MCP in `api_validate_value()` (names with `email`, `username`, `reply_to`, `bcc`).
- Sign-in providers in `pg_signin_finish()`, incoming mail in `pg_mail_address_list()`, Workspace recipients in `ws_mail_send_addresses()`, bookings in `pg_booking_customer()`, imports, marketplace buyers, the shipment lookup.
- The sign-in lockout counter, the block list, the Workspace's sender blocks, the consent token (`pg_privacy_normalize_email()`), the referral and offer fold: one entry for both spellings.

## What was left?
- An account or contact stored in letters is found but not rewritten. The personal data export and erasure look for both spellings (`_pg_privacy_export_in()`), each compared exactly.
- Joins of two address columns (audiences, the survey's bookings, MailChimp's opted-out list, authors who follow their record) compare by the collation; so does the bounce record, whose unique key folds.
- The campaign profile import (CSV) and a new submission proposed by Pinegrap AI still refuse letters.
- A slip of the keyboard into letters (şirket.com typed for sirket.com) is a valid address now, no longer refused.

Related: docs/memory/core/mail-bounce-key-spelling.md, docs/memory/core/social-sign-in-address-match.md, docs/memory/core/contact-of-address.md
