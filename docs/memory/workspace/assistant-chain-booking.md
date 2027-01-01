---
name: assistant-chain-booking
description: A booking cancelled with its deposit given back in one chain card, and "Send the link again" on a booking as an assistant's change (email): what is refused, the order of the steps, the mails
---

## What does the chain hold?
- Two steps: the kind `booking` with `status` = cancelled, then action `refund` of the kind `order` on the booking's `order_id`. The refund is [[assistant-chain-order-refund]]'s; there is no second way for the money. Code of the booking's side: `includes/workspace/change_booking_chain.php`, loaded where it is used.
- Each step asks its own right: the booking's scope and the shop's. Both are tier 3: only a person's own press applies them, in a scheduled job and a flow too.
- The card says how the customer hears of the cancellation (`pg_booking_message_ahead_text()`), the amount and through which service it goes back. The step carries the mark "E-mails the customer" only where a mail goes.
- A cancel that tells nobody says so as Edit Booking does (`ws_booking_cancel_told_text()`, #24323): of a booking that is over "The booking has ended: cancelling corrects the record and sends the customer no message.", of a visitor's hold nothing. Before, the first asked to tell the customer, the second promised an e-mail.

## Does the card of a booking made or confirmed say it?
- Yes, with the same sentence and mark (`ws_booking_told_ways()`, #22547): a booking made as confirmed, and a request or a hold confirmed. Before, the card was silent and the confirmation went out at the press. A request, "done", "no show" and a booking confirmed already say nothing.

## When is the refund refused?
- The booking has no order, nothing was paid through it, or the money was given back already: a sentence says which and that the cancellation is proposed on its own (`ws_booking_chain_refusal()`). The state is `pg_booking_deposit_view()`'s, as on the booking's screen.
- Without the shop's right the answer is that right's refusal, never what became of the order's money.
- A booking without an order: the assistant has no order id to give, so `ws_ai_propose_chain()` says it before "Do not guess ids". The kind's guide says the same for a request that proposes no refund: nothing was paid, the cancellation alone, no order looked for and no number asked (#22180).

## Which step comes first?
- The cancellation first: the refund that follows no longer carries `cancel_booking` (`ws_booking_chain_fields()`), so the booking's cancellation mail goes once. A full refund still cancels the order.
- The refund first: it takes the booking with it, and the booking's step counts as done (`ws_change_chain_already()`; `reason` is not compared, as it goes to the notes).

## How many mails does the customer get?
- Two, about two things, as from the two screens: "Booking cancelled" from the booking, and the order's own cancellation mail with the amount given back. Neither goes twice (confirmed 1, 2026-12-27); the card says on each step that a mail goes.

## The link, sent again?
- Action `email` of the kind `booking`, no fields: `pg_booking_link_again_send()`, the function of "Send the link again" on the booking's screen, with the same refusals (closed, no mail) and the booking's right. Tier 3.
- Neither the card, the answer nor the log holds the address or the link. The model reads the address in the booking's record, so the kind's guide tells it never to write it (#22182).
- The screen has no limit on repeats, so neither has the action; each one is a press.
- In a chain that cancels the same booking it is refused: a cancelled booking has no link. A step that died after its mail went is not run again (`pg_booking_message_mailed()`).

## How is a booking named on a card?
- By number, service, time and staff (`ws_ai_agenda_booking_label()`), never by its customer, and only to whoever may open it: `ws_change_reader_name()`. A single card of a booking said only "Change · Booking" before.

Tests: `tests/workspace_change_booking_chain_test.php`, scene `tests/helpers/change_order_refund_scene.php`.

Related: docs/memory/workspace/assistant-chain-order-refund.md, docs/memory/workspace/assistant-booking-move.md, docs/memory/workspace/assistant-chains-census-bookings.md
