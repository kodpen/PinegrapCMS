---
name: on-account-order-ships
description: An unpaid order placed on the ERP account (orders.erp_on_account 1) is prepared at once like cash on delivery; the one rule, its readers, the "Account needs attention" warning, the automatic label
module: order_list, pick_waves, account_attention
---

## Is an unpaid order on the ERP account prepared before it is paid?
- Yes. It enters To ship, the pick waves and Pack at once. It stays unpaid ("On account", "Awaiting payment") until the receipt of its invoice marks it paid, as for any debt of the account.
- "On the account" is the payment method the order was placed with, not that its customer has an account: a bank transfer of the same customer still waits for its money.
- Cancelled orders and a part the gift cards left unpaid keep their rules.
- Owner (2026-12-25): yes, it is prepared at once. Before, staff marked unpaid orders paid to send them.

## Where is the rule?
- `pg_order_payment_waits_sql($cod_on, $on_account_known)` (`includes/fn/order_list.php`) with `pg_order_on_account_sql()`. Called with `(false, false)` it asks "is it unpaid", which such an order is.
- Readers: To ship (list, menu count, Operations Desk, Next up, digest, older orders), `pg_pick_payment_ready_sql()` (waves, Pack, held units, the ShipWorks feed's note). None has a payment test of its own; `tests/on_account_order_ships_test.php` names them.
- Its ship-by day counts from the order date (`pg_pick_payable_from()`).
- The daily digest sheet names it "Put on the customer's account and not shipped" and lists its payment only once it is sent.

## What does an account over its limit or overdue do?
- A warning, never a stop: "Account needs attention" over View Order's head and beside the order in a wave's Addresses. Pack names no payment and shows none.
- `pg_orders_account_attention($order_ids, $user)` (`includes/fn/account_attention.php`): unpaid orders on the account alone, read together, however many a wave holds. Without the ERP or its columns it asks nothing.
- The figures are the ERP's: `erp_credit_warning()` (active accounts, as the Accounts list) and `erp_overdue_accounts()` (`includes/erp/notify.php`): past the due day, whatever the reminder's threshold, less paid orders and what the money on the account covers.
- The limit, the debt and the link to the account only for who may open the Accounts list (`pg_erp_account_list_allowed()`); others read the name of the warning.

## Does it get an automatic carrier label?
- Not before it is paid: owner (2026-11-09), a label costs money (`shipment-label-auto.md`). Like cash on delivery it gets one when its pack is checked, or by Create Label.
- It is paid long after it went, so the automatic run takes only an address with a unit not marked sent; else the receipt would buy a label for goods already delivered.

## Is it still marked paid by hand?
- Payment Received stays, as the quiet button; its question says that the receipt does it and that the order is sent without it.

Related: docs/memory/commerce/cash-on-delivery-pick-pack.md, docs/memory/ui/dashboard-ops-ship-paid-only.md, docs/memory/erp/erp-credit-limit-and-on-account.md
