---
name: workspace-change-warning-by-right
description: The warning a waiting change card shows before it is applied is written for its reader's own right: which sentence stands where the right to the other record is missing, Edit Booking's same sentence
module: booking_cancel_order
---

## Who reads what in the warning of a waiting card?
- The warning is written for whoever reads the card. A sentence that names a record of another kind asks for that record's own right; without it a sentence stands that says what will happen and names nothing.
- Architect (2026-12-31, channel message 13999, point 2): a booking's cancel reads "A linked order will be cancelled too." without the right to orders. Who approves knows the result and does not see the record.
- An order that stays reads "A linked order stays as it is.", without the reason, which is the order's own.
- The other way round, an order's cancel or whole refund reads "A linked booking will be cancelled too." or "A linked booking stays as it is." without the right to that booking.

## Which function decides?
- `ws_change_warning_names($viewer, $kind, $id)` in `includes/workspace/change_card_warning.php`, by `ws_change_said_held()`: the right that reads what an applied change says ([[workspace-change-said-by-right]]), an application's scopes too.
- A new warning that names a record of another kind asks it, and has a sentence of its own for the other readers.
- One card, one warning: the channel, a task, a job's work card and its drawer, the Assistant and the question of Apply all take it from `ws_changes_map()`. The bell, the e-mails and the API's change carry no warning.

## What is an assistant told?
- `card_warns` of `propose_change` by the right of the person who asked; where others read the answer (`ws_change_told_to_others()`), nothing of another kind is named, whoever asked (`ws_change_card_warns_viewer()`).

## What does Edit Booking say?
- The card's sentence, from `pg_booking_cancel_order_ahead_text()`, then "Switched off, it stays open for payment." under the switch "Also cancel the unpaid order".
- `pg_booking_cancel_order_named($user)` is the right there (roles 0 to 2, or commerce). Without it the closing message and the Deposit line name no order either, and the offline payment is not mentioned.

Tests: `tests/workspace_change_warning_by_right_test.php`, `tests/booking_cancel_order_test.php`.

Related: docs/memory/workspace/workspace-change-card-warning-told.md, docs/memory/commerce/booking-cancel-deposit-order.md
