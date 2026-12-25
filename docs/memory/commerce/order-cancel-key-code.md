---
name: order-cancel-key-code
description: A cancelled order frees its one-use key code, a restore uses it again (#20753): orders.key_code, a code staff switched off stays off, the notice when another order has it
module: order_key_code
---

## What happens to a one-use key code when its order is cancelled?
- Owner (2026-12-25, agent channel poll 530): cancelling frees the code, restoring the order uses it again, the same when the customer cancels. A code whose last day has passed stays as it is.
- Before (#20753) the code stayed switched off, and with the Report setting "Offer Code" nothing on the order named it, while an offer's usage limit gave its use back (`pg_offer_usage_counts()` counts complete and exported orders).
- One function does both, under the order's cancel lock: `pg_order_key_code_move($order_id, 'free'|'take', $user_id)` in `includes/fn/order_key_code.php`, called by `process_order_cancellation_locked()` and `pg_order_restore_cancelled_locked()`, so every cancel goes through it: staff, customer, API, Workspace, the unpaid transfer job, a marketplace.
- A cancel of some lines or a return is no cancel of the order: the code stays used.

## Where does the order keep its code?
- `orders.key_code` VARCHAR(50) NOT NULL DEFAULT '', written by the completing UPDATE for every key code, one-use or not, whatever its Report setting, as the key code itself is spelled. Empty on an older order: nothing is guessed from the offer code, and its cancel frees nothing.
- View Order shows it as "Key Code" when it is another word than the Special Offer Code; the order export has a `key_code` column at the end once an order of the file has one; the API answers `key_code`. Order Again does not copy it. Erasing a person empties it: the key code's notes may name them.

## How is a code spent by an order told from one staff switched off?
- By its time. The completion switches the code off with `key_codes.timestamp` = the order's `order_date`; every edit by staff, an import or the API writes its own time. A code is freed only when it is off and its time is the `order_date` of an order that names it.
- So a code that staff saved after the order, or switched off before it, stays off. A code already off is not written by a completion. The files may land before the column: the time is written, the name is not, and nothing is freed.
- A restore writes the order's date on the code again, so a second cancel frees it.
- A write to `key_codes` that a person makes must set `timestamp`, and nothing may change `orders.order_date` of a placed order, or this stops holding.

## What when two orders have the same code?
- The code is freed only when no other complete or exported order that got something from it (`pg_order_key_code_gave()`) holds it. Of two orders that used it at once, the second cancel frees it. The look for that order reads the orders without an index of its own: 51 ms over 163,840 orders on MariaDB (confirmed 1, 2026-12-25).
- A restore whose code another order used meanwhile goes through; the code stays with the other order and `pg_order_key_code_elsewhere_text()` says so on View Order, in the Workspace and in the API's answer (`key_code_note`).

## Tests?
- `tests/order_cancel_key_code_test.php`.

Related: docs/memory/commerce/offer-use-at-submit.md, docs/memory/commerce/order-restore.md, docs/memory/commerce/order-cancel-overview.md
