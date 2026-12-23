---
name: erp-purchase-order-double-press
description: Two people or two presses on one purchase order: a save from an outdated screen is refused once, the invoice draft is made under the row lock, status moves announce once.
---

## What happens when two people edit the same order?
- Edit Purchase Order works as Edit Quote does: the form posts `erp_purchase_order_shown_hash()` of the order it was opened on (hidden field `d`), and `erp_purchase_order_save()` compares it with the row it has locked. A difference refuses the save once ("Somebody changed this purchase order while you were editing it…"); what was typed stays, and the second save replaces the order.
- The hash covers what the form writes: supplier, dates, currency, rate, lines and notes. The status is not in it, so marking the order sent does not stop a save.
- A caller without a hash (the API, MCP) saves as before.
- Before, the later save took away the lines the other person had added, unseen (#19045, PR #19031).

## Why is the draft from an order made under a lock?
- `erp_purchase_order_to_invoice()` opens a transaction, locks the order row (`SELECT … FOR UPDATE`), reads what is left (`erp_purchase_order_order_progress()`), writes the draft (`erp_invoice_draft_save()` nests in it) and commits.
- Before, two presses at once (screen or `POST /erp/purchase-orders/{id}/invoice`) both read the same remaining quantity and made two drafts with the same goods; issuing both brought the stock in twice and raised the average cost on goods never received.
- Now the second press waits, then finds every line on the first draft and is refused with the usual "already on a purchase invoice or a draft".

## How are status moves kept to one?
- `erp_purchase_order_set_status()` moves only from the status it starts from: a cancel `WHERE status NOT IN ('cancelled', 'received')`, opening again `WHERE status = 'cancelled'`. No row moved means another request got there first: the refusal is read again from the order and nothing is announced.
- A cancel therefore never overwrites an order whose last goods came in between the read and the write.
- `erp_purchase_order_mark_sent()` claims the first send with `UPDATE … SET sent_at = … WHERE sent_at = 0`; only the request that moved the row announces `erp.purchase_order.sent`. Neither update touches a cancelled or received order.

Tests: tests/erp_purchase_order_double_press_test.php, tests/erp_purchase_order_save_meanwhile_test.php. Related: docs/memory/erp/erp-purchase-orders.md
