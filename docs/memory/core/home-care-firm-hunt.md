---
name: home-care-firm-hunt
description: Bug hunt of a home care firm's two months (2026-12-28, #22850): visits and invoices as activity, an erased customer's repeating invoice, visits in the export and on the erase screen; read clean, left
module: privacy, privacy_export, privacy_public_addresses, privacy_retention
---

## Which story is walked?
- A firm sends carers to old people at home: the enquiry with health answers and a doctor's letter, the contract, visits morning and evening, a night shift, an ill carer, one who leaves, the daughter who pays, hours to invoices, a stay in hospital, a death, the copy and the deletion the family asks for.
- Only the seams between features: each feature was hunted alone before.
- Tried on a sandbox: the copy, the erasure and the keep period's check of one customer with an invoice, a repeat and visits. The rest was read.

## What was fixed (#22850)?
- A keep period for passive contacts took a customer who is visited every day and billed from the accounting, but never signs in and never orders: visits (`ws_events.ends_at`), invoices and quotes of the person's account are activity now (`pg_privacy_rule_activity_checks()`).
- An erased customer's repeating invoice went on: every month a new invoice, with the name and the notes kept in its form. The erasure stops it and empties the form (`_pg_privacy_erase_apply_erp_invoice_recurrences()`); invoices already written stay.
- The copy a person asks for left out the customer visits that the erasure counts. It lists title, times and day (`pg_privacy_export_visits_sql()`), never the team's note.
- The card "Still to come for the person" on Erase Personal Data said nothing of visits ahead or of the repeat it stops. Visits are one row, first day to last (`pg_privacy_coming_visits()`); each repeat is a row that opens its invoice.

## What read clean?
- A visit over midnight on the calendar, in the night's plan and in Today (`schedule.php`, `plan_night.php`, `calendar.php`, `home.php`).
- A carer who leaves: visits and tasks handed over with a clash check (`user_hand_over.php`); a left carer stays on a visit until somebody takes them off, and it never passes to whoever saves it.
- Hours to an invoice draft: rows locked, a refused draft leaves them free, a rate per person; the rates are shown only to who may make the draft.
- An invoice written by a repeat: one date once, also with two runs side by side.

## What was left?
- An erased customer's visits ahead stay on the calendar without the customer, and staff remove them: the title and the note are the team's own words.
- A stay in hospital has no pause: visits are deleted or moved by hand, a repeat is stopped and started again.
- Another price on 25 December is typed on the draft's line.
- A leave names bookings that fall on it (`leave-bookings-other-ways.md`), not visits; the calendar shows both.
- There is no mark that somebody has died: staff disable the account (`funeral-home-hunt.md`).

## What was not walked?
- The enquiry's file and its readers, the carer's form sent twice on a bad line, the daughter's My Invoices, a signed contract, a credit note: see `practice-two-months-hunt.md`, `kindergarten-enrolment-hunt.md`, `law-office-hours-hunt.md`.

Tests: `tests/home_care_firm_hunt_test.php`, `tests/privacy_erase_test.php`.

Related: docs/memory/core/personal-data-erasure.md, docs/memory/core/privacy-retention-rules.md, docs/memory/core/erased-public-addresses.md, docs/memory/workspace/workspace-visit-contact.md, docs/memory/erp/erp-recurring-documents.md
