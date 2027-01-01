---
name: order-restored-mail-missing
description: The e-mail "Your order stands" to the customer of a restored order names what could not be given back in place of "You do not need to order again"
module: order_restored_missing
---

## What does the customer read when a restore could not give everything back?
- Architect (2026-12-31, channel message 14000): an order that came back whole keeps its text. With something missing, "You do not need to order again." goes and what is missing stands in its place; the e-mail still goes at once and promises nothing.
- "These are missing from your order at the moment:" with a list, product or event date × the number missing; "Your booking stays cancelled: <service · time>."; "Your subscription to <product> is not started again."
- The subscription's sentence is an addition to the ruling's list (its coordinator, 2026-12-31): only one this order started and this cancellation stopped (`subscriptions.cancelled_at` from the order's on); one that ended or was cancelled before is not named.
- Before, a customer whose units were sold meanwhile, or whose booking stayed cancelled, was told that nothing was left to do.

## What does it never say?
- The shop's own figures: what is in stock, how many places are free, the stock location. They are for staff (`order-restore-says-missing.md`). Only this order's units are named.
- The pre-order limit: the order may still get its goods.

## Who builds it?
- `pg_order_restored_missing()` reads what the restore found (`$found` of `pg_order_restore_cancelled()`), inside `pg_order_mail_lang()`, so names, dates and sentences are in the language the customer ordered in; `pg_order_restored_missing_html()` draws the block. Who gets the e-mail did not change (`order-mails-follow-its-state.md`).
- No setting holds a text of the site's own for this e-mail. If one comes, the block stands outside it.

Tests: `tests/order_state_mails_test.php`.

Related: docs/memory/commerce/order-mails-follow-its-state.md, docs/memory/commerce/order-restore-says-missing.md
