---
name: change-order-cancel-money
description: What a card, a chain's step, a scheduled "cancel", the API and an assistant say of the money of an order a change cancelled: refunded, to give back by hand, no clear answer
module: ecommerce, order_cancel_parts, order_refund_attempts
---

## What is said once a change cancels an order?
- What became of its payment, in the order screen's own words: "To give back by hand: $81.02. The payment was NOT refunded automatically. …", the gift card and store credit sentences, "The payment has been refunded.", or, after "Refund as store credit", "The money of this order was given as store credit.". Before, the card ended with "Done" and "Applied" though the payment service gave nothing back (#21962).
- Nothing where nothing was owed: a transfer that never arrived, a free order, one refunded in full before.
- What a till paid back already (a return refunded from the ERP card before the cancel, `pg_credit_refund_cancel_owed()`) is left out of the sum and named: "$33.00 was paid back already, as the ERP records.". All of it paid back: "Mark the refund as processed on the order's screen." (PR #23985).
- While a refund attempt has no clear answer, nobody is told to send the money: the sentence names the attempt to settle on the order's screen.

## Which function says it?
- `ws_order_money_left($order, $outcome)` in `includes/workspace/change_order_money_left.php`: `state` ('', refunded, by_hand, unclear), `mark` (the folded card's words, '' when nothing is left to do), `lines`. It keeps no list of its own: `pg_order_refund_waits()`, `pg_order_cancel_refund_owed()`, `pg_order_refund_instruction()`, `pg_order_cancel_parts_lines()`, `pg_refund_attempt_open()`.
- `ws_order_money_notice($order_id, $outcome)` is the way in: the same with `link`. It serves a refund without a cancel too, given `refund_status`, `payment_by_hand` and `amount`; a refund the service refused takes its words here (`assistant-chain-order-refund.md`).
- `$outcome` is the cancel's own answer, given right after it: only that knows of a refused void of a pending payment, and the service's words.

## Where is it said?
- In the writer's `notice` (`ws_change_write_order()`), so the press, the card, the Site Log of a scheduled action or a flow, the result of a flow's box without a channel and `warnings` of `POST /workspace/changes/{id}/apply` carry it; no decision and no line of a channel does ([[workspace-change-said-by-right]]).
- On the card: "Applied · 2 steps · $81.02 to give back by hand", the sentences and "Open the order" (`ws_order_money_told()`), in the `found` place that `assistant-looks-after-apply.md` describes, with `owed` true. A job's card and a past conversation say the words as well.
- `left_to_do` of a change in the API, empty when `hidden`.
- To an assistant: the card's state in its talk and in `read_card` (`ws_order_money_state_told()`), for an asker who may read the values.

## Does the card keep it for good?
- No: it is read from the order each time. "Mark refund as processed", a refund as store credit or a restored order takes it off.
- One case stays: a payment the cancel's void gave back beside a gift card part. The site has no place to record that such a card part was returned.

## Which cancels are not this path?
- The Orders list's bulk cancel and the row's Cancel say it themselves (`order-cancel-card-parts.md`). No bulk card cancels orders: `order` is no kind of a bulk change.

Tests: `tests/workspace_change_order_money_left_test.php`, `tests/assistant_chain_card_test.php`

Related: docs/memory/commerce/order-cancellation-flow.md, docs/memory/commerce/order-refund-attempts.md
