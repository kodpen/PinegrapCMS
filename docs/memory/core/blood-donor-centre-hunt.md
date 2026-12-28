---
name: blood-donor-centre-hunt
description: Bug hunt: three months of a blood donor centre without a shop (booking a place, health questions, put off, urgent call, reminder, cancelled visit, erasure), read at the seams
---

## What was looked at?
- The hand-overs between bookings, calendar events, forms, contacts, groups filled by rules, campaigns, SMS, flows and the erasure on a site that sells nothing.

## What did it fix? (PR #22871)
- A flow a booking started did not leave when the same donor booked again: the 90-day reminder reached who had a visit ahead (`workspace/workspace-flows-leave-bookings.md`).
- "Add to or take out of a contact group" failed in every flow a booking started (`workspace/workspace-flows-contact-group-box.md`).
- A flow waiting from a booking to its day still wrote by e-mail, SMS or WhatsApp after the booking was cancelled (`workspace/workspace-flows-email-record-person.md`).

## What read clean?
- A health form saved half-way and finished later: required signature, branches, date rules, what the form gives, once.
- Group rules for the urgent call: a contact field, the town, Last visit not within 90 days, consent, not in another group; the "did not" rules by address for a couple.
- SMS campaigns: consent and the left-out groups by number. Two people on one address: bookings, reminders and an erasure stay with the one meant.
- An erasure: coming bookings cancelled with the place given back and staff told, past ones kept without the person; waiting flow runs end. A merge moves the waiting runs.
- A room closed over bookings warns; a survey of a cancelled booking is not sent.

## What is missing, and no fault?
- Bookings have no waiting list, no cancel of a whole day, no visit entered with a past date, no no-show event and no count of visits to give a badge on.
- A product form asks no age. A group rule cannot ask "answered within N days", so a four-month deferral is a group staff or a flow keeps.
- A group filled by rules is up to an hour old; an urgent call presses Refresh now first.

## What was not walked?
- By memory of earlier hunts only: the booking widget at 390 px and in a second language, the firm's page (form list with a viewer filter), the Summary tab's figures.
- A sent e-mail or text, WhatsApp, a counter on a campaign page.

Related: docs/memory/designer/veterinary-clinic-hunt.md, docs/memory/commerce/practice-two-months-hunt.md
