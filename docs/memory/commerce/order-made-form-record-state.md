---
name: order-made-form-record-state
description: How a form record an order line made says that its order is cancelled or its ticket given back, which lists of attendees leave it out, their switches, how returned places are matched to records
module: order_made_state
---

## Is the record of a cancelled or returned ticket still an attendee?
- No. A record an order line made (`forms.made_by_order_item_id`) has a state, read from the order and never written on the record: `order_cancelled`, `given_back`, `partly_given_back`, or none. A restored order or a return taken back brings it back by itself.
- Before, a door list, the Summary and the exports still counted it, and somebody had to delete it or set it to Incomplete.
- A record without the link (made before the column, or by no order) has no state and no screen says anything.

## Which function answers it?
- `pg_order_made_states($form_ids)` in `includes/fn/order_made_state.php`, for one record or many: at most six reads for every 2,000 records. `pg_order_made_state_sql($state, $page_ids)` is the condition a list adds; `standing` is every record but cancelled and wholly given back ones. A new list of attendees uses it, never its own sum of returns.
- It is loaded where it is used; on a form no order made a record of it asks one short query.

## What counts as given back?
- The units whose ticket the door refuses (`event-tickets-returns.md`): refunded returns and View Order's refund by lines, a unit both name once. An amount refunded without lines, a return not refunded yet and an unpaid order change nothing.

## Which record is a returned place's?
- One record for several places stays and says "Partly given back: 2 of 5".
- One record a place: the units are those of the void tickets, else the pieces the refunded returns name; the line's n-th record is its n-th unit while it has as many records as units. Where that cannot be told, every record of the line stays and says "Partly given back": a list counts too many rather than hiding a guest who comes.

## Who leaves such records out, and what brings them in?
- Submitted Forms shows them with a pill in Status and has the filter "Ticket"; Delete All Forms takes what the list shows. Its Summary, Export and Export to Excel leave them out: "With cancelled tickets", or the filter naming a state, brings them in. "Export this view to Excel" writes the rows on screen, their pill in Status.
- A designed list (Form List View), with its feed, map, sitemap and search: List Settings, "Cancelled and given back tickets" (`cancelled_tickets`), off for every list. The record's own page still opens.
- A classic Form List View, its directory, feed and sitemap: always out, without a switch, as its settings are columns. Records without the link hold 0, so no running list lost one.
- Contact groups by rules ("Sent a form", a form's answer), a waiting survey about the form, and the messages of a flow started by `form.submitted`: always out.
- API and MCP: `ticket_state`, `ticket_units_back`, `ticket_units` in a submission, the filter `ticket_state` (every record by default); an assistant's read_module takes it as `status`.

## And the answers on the order itself?
- View Order, Print Order, the orders export (#22969), the customer's order page in every layout and the packing slip (#23155) mark a returned piece's answers "Returned" (`pg_orders_units_back()`). The API's `answers` do not.

## What still counts them, and why?
- The dashboard's Forms card and a goal on forms count what was sent, not who comes.
- A waiting campaign of a "form submitted" profile names a contact, not the record, so it cannot be told.
- An event's places, its reminders, notices and the check-in follow the order themselves (`event-refunded-places-read.md`).

Tests: `tests/order_made_state_test.php`.

Related: docs/memory/commerce/order-made-form-record-link.md, docs/memory/commerce/event-tickets-returns.md, docs/memory/commerce/event-tickets-returns-which.md
