---
name: erased-person-shown
description: What a screen, a paper, an export, a form, the API and an event show where an erased person's e-mail address was: pg_privacy_shown_address() and its three answers, what a form saves
module: privacy
---

## Which columns hold a person token?
- An erasure keeps the row and writes 64 hex characters (`pg_privacy_person_token()`) into `orders.billing_email_address`, `erp_accounts.email`, `erp_invoices.account_email`, `erp_document_mails.to_address` (a list with commas), `bookings.email`, `ws_approval_guests.email`, `privacy_requests.email`, `application_reviewers.email`.
- Nobody reads one of them raw to show, export, answer or send it: `pg_privacy_shown_address($email, $as)` (`includes/fn/privacy.php`). In a list only the erased ones change.

## What does it answer? (architect, 2026-12-25)
- `'words'`: "Erased", for a screen and an export a person reads (orders CSV, lists, reports).
- `'api'`: null, for the API and an event; the field is declared `string?`.
- nothing given: an empty text, for a paper, a form's field, a recipient, and a file another program or the importer reads (Paraşüt sheets, accounts CSV, ShipWorks).

## What does a form save?
- The field stands empty; `pg_privacy_kept_address($typed, $stored)` keeps the token when it is left so, or the record would no longer be known as the erased person's. A new address typed there is taken. In use: current account, booking.
- An erased person's booking can be saved without an address or a phone.

## Does a mail go out to one?
- No: `create_auto_email_campaigns()` takes the token for no address, and so do the booking messages, the ERP document mails and MailChimp's order sync.

## What does a new reader do?
- Asks the function and joins the lists of `tests/privacy_paper_address_test.php`.

Related: docs/memory/core/privacy-copied-texts.md, docs/memory/core/erased-public-addresses.md
