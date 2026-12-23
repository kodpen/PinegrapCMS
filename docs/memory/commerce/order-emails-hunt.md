---
name: order-emails-hunt
description: The bug hunt of the e-mails an order sends its customer (2026-12-02, PR #12964): eight faults fixed, the e-mails rendered on a sandbox at 600 and 390 px, what read clean, what was left
---

## Which area was hunted?
- The e-mails an order sends its customer: the receipt (`pg_order_complete_receipt()`, `get_order_receipt.php`, `get_order_receipt_in_plain_text.php`, `templates/order_receipt.php`), the shipped e-mail's tracking fields, the cancellation and refund e-mails, and the set password link.

## What did PR #12964 fix?
- The classic receipt e-mail drew the session's order: an error text for a first order or a payment service's message, the previous order's receipt for a second one (`commerce/order-receipt-email-drawing.md`).
- The plain-text receipt dropped a symbol stored as an entity, so its amounts had no currency.
- The cancellation e-mail named a foreign-currency order's total with the base symbol (`commerce/order-currency-screens.md`).
- The payment method was printed raw in English ("Credit/Debit Card") in both receipts, and the HTML one had an English "Card Type:" with the value unescaped.
- The HTML receipt named countries as stored ("Turkey") while the plain text said "Türkiye".
- The phone-only labels ("Item:", "Price:", "Amount:") stood beside the column headings in the e-mail at every width.
- Clutter: a label of an empty shipping-form answer with stray tabs, a trailing "; " after a method without a description, "City,  Zip" with a missing state.
- The plain-text recurring line printed its period in English.

## What was rendered?
- On a sandbox (starter Turkish site, order 1171): the receipt e-mail page and the cancellation e-mail as saved HTML at 600 and 390 px, light and dark; the plain-text receipt as text.

## What was left?
- At 390 px the starter's receipt e-mail page is 432 px wide: its stored content pads 40 px inside a 20 px frame, leaving 310 px for the five-column table. The same stored layout tells the reader to print the page and that an e-mail copy will follow. Both live in `data/backups` starters.
- The return refund mail (`pg_return_money_text()`) and the store credit mails write amounts with the base symbol; returns have no order currency anywhere yet.
- A cancellation or a return answered from the panel is mailed in the panel's language, though `orders.legal_acceptance` keeps the checkout's: `pg_order_mail_lang()` is there for them (`core/reader-language.md`).

## Which BCC fault was found later?
- `pg_order_receipt_bcc_list()` compared addresses case-sensitively, so a product's receipt BCC typed as `orders@shop.com` beside the store's `Orders@shop.com` (or two products in different capitals) mailed that inbox one receipt copy per spelling. It now keeps one copy per lowercase address, the first spelling kept (bug hunt #15783).

## What read clean?
- The receipt's split copies and the set password link (customer only, `secret`), the plain-text header/footer in the order's language.
- The shipped e-mail's tracking fields (`pg_shipment_merge_fields()`), the cancellation e-mail's escaping and gating (marketplace orders not mailed).
