---
name: two-day-conference-hunt
description: Bug hunt of a two-day conference (2026-12-25, #20271): call for papers, programme and speakers that name each other, one buyer with ten attendees, the caterer's list; fixed, read clean, left
module: event_tickets_page, event_check_in_list, order_completion
---

## What was walked?
- On a sandbox: an English site in Swiss francs, Europe/Zurich, the panel in Turkish. A designed form run as an application programme; Speakers and Sessions as two collections, a session naming several speakers; one company buying ten passes with a form each, two times over; the attendee records the product's Submit Form makes; the tickets, the door, the exports.
- The door, the tickets and a changed event were walked before: `event-day-door-hunt.md`, `event-tickets-hunt-3.md`, `event-changed-after-sale-hunt.md`.

## What was fixed?
- A ticket and the door's list named an attendee by the first name alone, or by the firm: `event-ticket-guest-name.md`.
- Two dietary wishes ticked on a product form reached the attendee's submitted form as one answer, "Vegan, Gluten-free": a choice the form does not have. The Summary counted it apart, no filter found it, and Edit Submitted Form showed it as an extra box. Each choice is a row now, on create and on update (`pg_order_line_fill_field_values()`); the e-mail address of each chosen option gets its message too. Records made before keep the joined answer.
- The door's search found an attendee's phone only through a contact mapping no product form has. A field named for a phone counts now.

## How does an organiser get the list for the caterer and the badges?
- The pass has a product form per quantity (name, firm, dietary wishes as a check box group) and "Submit Form", Create, One Form per Quantity, on an attendee form whose fields take `^^first_name^^`, `^^diet^^`…. Submitted Forms then holds one record an attendee: Summary counts the diets, Export and Export to Excel give the badges.

## What read clean?
- Names in seven scripts, quotes and `=SUM(1)`: cart, checkout, order page, tickets, door, both files.
- A paper with an accented file name and `<` in its title, its two e-mails, the text of the acceptance e-mail.
- Sessions by day and room from the address, a speaker's page listing the sessions that name them as first or second speaker, a session moved to another room.
- Ten passes with 8.1 % tax, the company and its tax number on the order; one place given back voids one ticket.

## What was left?
- A place given back, or a cancelled order, writes nothing on the attendee's submitted form; the lists leave it out: `order-made-form-record-state.md`.
- A record a product makes announces no `form.submitted`: no flow or webhook starts from it, only the campaign profile.
- A session's time is the site's clock with no zone named; only calendar events give a file for a visitor's own zone.
- The survey, the reminder and the tickets mail go to the buyer, not to each attendee. No report sums sales by product with tax.
- A name on a placed order is corrected on View Order (`order-line-answers-edit.md`).
- Not walked: the reviewers' scoring, the early price's last minute, the member's price, a card payment, the ERP invoice, two telephones at the door, a mail server.

Tests: `tests/event_tickets_page_test.php`, `tests/event_check_in_test.php`, `tests/order_completion_test.php`.

Related: docs/memory/commerce/event-tickets.md, docs/memory/commerce/city-run-hunt.md, docs/memory/commerce/order-completion-lines.md, docs/memory/core/application-review-overview.md
