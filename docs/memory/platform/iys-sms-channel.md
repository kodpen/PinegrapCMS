---
name: iys-sms-channel
description: İYS MESAJ channel (PR #3806): contacts.iys_sms_status (11.0.136), the SMS consent rows pushed for a mobile number, İYS's SMS changes pulled and matched to the contacts' numbers
---

## What does the column hold?
- `contacts.iys_sms_status` VARCHAR(16) '' / approved / refused (11.0.136, #3570): what İYS last said about the contact's mobile number on the MESAJ channel, as `iys_email_status` (11.0.39) for the address. Nothing reads it to narrow sending (#2430: sending is every opted-in number İYS has not refused, and a refusal stops it through the consent log).

## When does the job handle SMS?
- In the same `pg_iys_run()` as e-mail, behind the same gate (complete account, e-mail switch on), once `pg_schema_has('contacts', 'iys_sms_status')`. There is no separate SMS switch: the card labels the one switch "E-mail and SMS" (`iys-settings-card.md`). One shared push cursor and one changes cursor serve both channels.
- Dry run as for e-mail: counts the rows ("consent answer(s) would be pushed"), calls nothing, leaves the cursor.

## Which number does a row go to?
- `consent_log` rows `sms`/`marketing`, source not `iys`. `pg_iys_push_number()`: a `checkout` answer goes with the billing phone of the contact's latest placed order (the box asked about it) while that is a mobile; else the contact's `mobile_phone`.
- A refusal goes with every number marketing to the contact is sent to (`pg_iys_push_numbers()`, bug hunt 2026-12-17): the `mobile_phone` and, when the contact answered at a checkout, that billing phone; before, a checkout yes stayed in İYS for the billing phone after a no given elsewhere.
- `pg_iys_sms_recipient()`: Turkish mobiles only, as `+905xxxxxxxxx` (`pg_sms_number()`); a landline, a number abroad or none is `skipped`. `pg_iys_sms_consent_body()` = the e-mail body with `type` MESAJ.
- A 2xx sets `iys_sms_status` on the row's own contact only; other contacts with the number get it from the pull.

## How is a pulled change applied?
- `pg_iys_sms_changes_parse()` reads the MESAJ items (ONAY/RET, Turkish mobile) of the page `pg_iys_changes_parse()` reads; the e-mail reader is unchanged.
- `pg_iys_apply_sms_changes()`: per page, the contacts whose `mobile_phone`, without `pg_sms_number_separators()`, is one of `pg_iys_number_variants()`, plus the contacts whose latest placed order's billing phone is and who answered at a checkout: the same contacts `pg_sms_marketing_permission()` reads before sending. `pg_iys_sms_contacts_by_number()` (pure) confirms each with `pg_sms_number()` and keeps a contact once per number.
- Why the checkout path (PR #7241): a RET for a number held only as a checkout contact's billing phone matched no contact, so the contact's `granted` checkout row kept marketing SMS going to that number after İYS's refusal.
- RET: a contact whose last `sms:marketing` row is `granted` gets a refused row (source `iys`, never pushed back), so sending stops (`pg_iys_sms_refusal_needed()`); then `iys_sms_status` for all of them. ONAY only sets the status.

## What is not verified?
- No İYS account and no database: the MESAJ field names and the `+90` recipient form come from İYS's published documents; the step was not run twice on a dev DB.

Related: docs/memory/platform/iys-client.md, docs/memory/core/sms-consent-box.md, docs/memory/platform/sms-and-iys-rules.md

## Which order is the "latest placed order"?

`pg_sms_checkout_order_sql()` (`includes/fn/sms.php`): the highest order id of the contact that is not `incomplete`; the push, `pg_sms_marketing_permission()` and `pg_iys_apply_sms_changes()` all use it.

A logged-in visitor's open basket carries `contact_id` from its creation, mostly with an empty billing phone; before #13304's fix it became the latest order, so marketing SMS to the checkout phone was refused, the push sent the contact's own mobile and an İYS refusal for that phone matched no contact.
