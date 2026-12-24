---
name: erp-auto-receipts-writer
description: What binds the part that writes an automatic receipt when an order is paid and takes it back on a refund (not built yet): the guard, the account, the Accounting pane's row, what is open
---

## Which rules bind the receipt?
- Architect (2026-12-24): the guard is the payment, not the order's origin. A payment that already has a receipt gets none, and one reader answers that for all callers, the invoice's closing receipt and the counter sale included.
- It is for what the provider or the till took, never the part a gift card paid, on the account the invoice would open or find (`erp_order_invoice_account_id()`), in the order's currency.
- No till for the method and currency (`erp_auto_receipt_till()`): none is written, the payment is not refused, and the order's ERP card says so with a link to the setting.
- A refund takes back its amount by a payment out of the same till, a cancel the whole; the receipt is never edited.
- Known: a provider's commission and its payout to the bank stay a transfer by hand.

## When may it run?
- After an open ERP transaction has ended, and after looking for a receipt with the order in `erp_cash_transactions.order_id`: Payment Received for many orders (#19604) writes one into the till the person picked. Otherwise the setting's till would win over the person's.

## What is the writer not finished without?
- The "Automatic receipts" row in Site Settings › Accounting. The owner edits only there; the card on ERP Settings is for a role 3 user. It goes in after #19547, #19551 and #19568, which hold those files.
- Its file defines `ERP_AUTO_RECEIPTS_WRITER`, which shows the card and the row.

## What is open?
- Bank transfer or payment at the door is read from today's text message switch (`pg_order_is_cod()`); nothing on the order says it. An order placed before the switch was flipped would land in the other method's till. The writer has to settle that.

Related: docs/memory/erp/erp-auto-receipts.md, docs/memory/commerce/cash-on-delivery.md
