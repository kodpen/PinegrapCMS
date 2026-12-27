---
name: edit-contact-query-count
description: Cost of opening Edit Contact: how many queries the card runs for a bare contact and for one with many orders, forms, bookings and groups, which part asks them, what is read once
module: contact_bookings, contact_of_person, booking_phone_person, lead_journey_view
---

## How many queries does Edit Contact run?
Sandbox, 2026-12-25 (issue #20816, PR #20846), before -> after. "Full" is 60 orders, 60 forms, 60 bookings, 39 to 41 groups, 2 accounts.

| Who opens it | Bare contact | Full contact |
|---|---|---|
| Administrator, Workspace on | 135 -> 88 | 195 -> 107 |
| Administrator, Workspace off | 104 -> 58 | 164 -> 77 |
| User (role 3) with 5 contact groups | 112 -> 64 | 493 -> 81 |

- The page itself is the same byte for byte: 0.6 to 0.8 MB for an administrator with the Workspace on. Database time of the full contact: 31 -> 25 ms, as the User 42 -> 15 ms.
- No count grows with the contact's rows (`tests/edit_contact_reads_test.php`).

## What keeps it above 60?
- The panel's frame (sign-in, settings, firewall, menu, footer): about 33 on every screen.
- The Workspace button (`ws_record_button()`): about 30, on some 18 screens. It loads the drawer's assets and settings at once; reading them when it is opened is a change for all those screens, so it is not made here.
- A card that has something to show asks its own fixed few: journey, order rhythm, tax exemption, feedback, scores; about 19 together.

## What was asked once a row?
- The contact group ticks: two queries a group. Now `pg_contact_form_group_states()` makes two reads in all, and a User's own groups are one read (`pg_contact_group_rights_of()`).
- Whose a booking is: one to three a person. Now `pg_contact_bookings_contact_ids()`: one read for the addresses, one for the accounts, one a phone number of the contact.
- Whether an account of the contact has panel work: two an account, asked by three cards. Now `pg_lead_journey_contact_accounts()`, read once by `edit_contact.php` and handed to them.
- A User's right on the folder of each form in the journey: about six a form. Now `pg_lead_journey_editable_folders()`, two reads.
- `validate_contact_access()` for a User: one a group of the contact until one matched. Now one joined query, for every screen that calls it.

## What must a change here keep?
- The set reads repeat the rule of a one-record helper: `waf_user_id_is_staff()`, `pg_folder_edit_access()`, `validate_contact_group_access()`, `pg_booking_agenda_contact_id()`. A change of one of those is made in its set read too; the test compares the answers.
- A new card takes the contact's accounts from `$contact_accounts` and reads none itself.
- Still asked a form: the journey on the Workspace customer card (`pg_lead_journey_card()`) and in the API (`api_lead_journey_rights()`).

Test: `tests/edit_contact_reads_test.php`.

Related: docs/memory/ui/contact-shared-form.md, docs/memory/commerce/contact-card-bookings.md, docs/memory/commerce/contact-card-tax-exemptions.md, docs/memory/visitors/lead-journey-view.md, docs/memory/workflow/new-page-speed-check.md
