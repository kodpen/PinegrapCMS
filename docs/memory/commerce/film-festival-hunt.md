---
name: film-festival-hunt
description: Bug hunt of a town's film festival (#20526): films entered for a fee, a jury, passes beside single tickets, sponsors' codes, a film replaced and moved to a bigger hall, volunteers, the door
module: calendar_event_notice, calendar_event_text, application_reviewers
---

## What was the area?
- One festival on the Events template, walked on a sandbox (2026-12-25): 60 screenings as calendar events in four halls, a whole-festival, a weekend and a student pass, single tickets, an application programme with a fee and three outside jurors, a volunteer programme, guests in English, German (euros) and Turkish.

## What was fixed?
- A film replaced and its screening moved in one save: the notice named only the old film, with the new hall. The e-mail's "Before" and "Now" carry both names, the text message says "It is now called …" (`event-changed-notice.md`).
- "Give out applications" gave a juror their own film to score. An entry whose submitter is the reviewer, by address or contact, is a conflict: never given, an unstarted review of it is taken back, a sent one stays (`core/application-review-reviewers.md`).

## How does Pinegrap give a festival pass?
- The pass is a product with a contact group, and an offer for that group makes a screening's ticket free. The seat is still booked, so a full screening stays full. A holder who signs in with the ticket already in the cart gets it free too.
- A sponsor's free tickets: an offer that needs a code, with one single-use key code a ticket. A code works in any letter case, for one ticket, and is refused afterwards.

## What read clean?
- A full screening, its waiting list, the places freed by the bigger hall; the tickets page, its calendar file (new name, hall, higher SEQUENCE) and the door at 390 px after the move.
- The entry with its fee, blind scoring and sending on a phone, decisions; "Unpaid" and the order link on the submitted form.
- One person as pass holder, volunteer and juror: one contact, each part apart.
- Volunteer shifts by the signed link: sign up, waitlist, cancel. The next in line is passed over while busy at that hour (`core/volunteer-waitlist-pass.md`).
- The Turkish guest's order, tickets mail and moved-event mail in Turkish.

## What was left?
- One ticket of an order of four cannot be given back: #20508. No report of what each screening or hall took.
- A new name alone tells nobody, by decision; a rename saved first and a move saved later names the buyer only the new name.
- The programme's Applications and Decisions tabs do not say that an entry's fee is unpaid; Submitted Forms does.
- Not walked: the student's proof upload, the press accreditation form, the audience's vote and the winners' page.

Related: docs/memory/commerce/event-tickets.md, docs/memory/core/application-review-overview.md, docs/memory/core/volunteer-overview.md
