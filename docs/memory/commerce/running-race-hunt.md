---
name: running-race-hunt
description: Bug hunt of a town's running race (2026-12-29, #23155) from the first entry to the race's day: a runner's answers on the order, in the start list and at the door; fixed, read clean, left
module: order_line_answers, order_made_forms, order_made_state, order_completion
---

## Which story did the hunt walk?
- Three distances (5, 10, 21 km), each an event sold through its own product: own places and price, a cheaper price until a date, a shirt size and an emergency contact asked per runner. The product's Submit Form makes the start list, one record a runner.
- A single runner, a parent with two children and a line of their own, a firm of twelve by transfer, a club code, a free sponsor entry, a counter sale, a full distance with a waiting list, a returned child, a place given to a friend, a race moved a week.

## What was fixed (#23155)?
- A counter sale of a product that makes a form record wrote `^^first_name^^` into the start list. Unanswered fields are empty now (`order-made-form-record-link.md`).
- A place given to a friend with "Edit the answers" stayed under the old name in the start list, and nobody was told. The save names the record to correct (`order-line-answers-edit.md`).
- The other way round: a name corrected in the start list stayed as it was at the door. Edit Submitted Form says under "Made by order" that the order keeps its own answers.
- The customer's order page and the packing slip showed a returned child as one who still runs. Both say "Returned" (`order-made-form-record-state.md`).

## What read clean?
- Event page, cart, checkout, receipt and mail with twelve runners in one line: every answer under its own runner; a missing answer names its runner.
- The cheaper price ends at midnight in the site's zone. The club code; the free entry.
- A full distance, the waiting list, its mail after a cancelled order.
- A part refund: the ticket void, the mail names the runner, the place given back; the door list and the start list's export leave the runner out.
- A race moved a week: the new date everywhere, a notice to those who entered; an issued invoice keeps its date.
- Payment Received on the firm's order takes "Awaiting Payment" off the door list; "Visitors by kind"; the tax report's total against the orders.
- A contact group by the answer "10 km", or by the product: the right buyers, a cancelled order's buyer left out.

## How does a club mail one distance?
- A group filled by rules, "A form answer" (distance) or "Bought a product". It holds buyers: the firm gets one mail for its twelve runners, a counter entry without an address none.
- "Bought a product" keeps a buyer whose place was refunded in part, "A form answer" does not count a returned runner's own answers.

## What was left?
- The start list and the order stay two copies; each screen points at the other, none writes the other.
- From 21 to 10 km is a return and a new entry: "Move to another date" offers events of the same product only (decided).
- A counter entry has no runner's name on the door list ("No name"): the counter says that the form is not filled in there, and "Edit the answers" offers no question that has no stored answer.
- The API's `answers` do not mark a returned runner; an event ticket's `state` does.
- Not walked: results and their page (`city-run-hunt.md`), a shirt swapped for another size, photos and the thank-you mail, erasing a runner who is not the buyer, an entry made by the API.

Tests: `tests/order_line_answers_test.php`, `tests/order_made_forms_test.php`, `tests/order_made_state_test.php`, `tests/order_completion_test.php`.

Related: docs/memory/commerce/city-run-hunt.md, docs/memory/commerce/event-tickets-returns.md
