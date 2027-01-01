---
name: order-own-tax-number-papers
description: Which papers, exports, API answers and webhooks of an order name the order's own tax number, which number a renewal's VAT check asks about, and what still reads the contact card
module: order_tax_number
---

## Which number do an order's papers and channels name?
- The one `pg_order_tax()` answers: the order's own, else its contact card's, and none for an order that names another person without a company (`order-own-tax-number.md`). Until #21464 these read the card, so a card corrected later changed an old order's paper, and a guest's typed number was printed nowhere.
- The printed order (`print_order.php`).
- Orders › Export: `tax_number` and `tax_office` after the other late columns, only in a file where an order goes by one. 20,000 orders with 60,000 lines: 1.57 s before, 1.63 s after (sandbox, 2026-12-26).
- Paraşüt with "Tax number of the order" as "Field that holds the VKN/TCKN": the buyer's card, the invoice (`_parasut_order_identity()`) and the draft Excel sheets (`edit_orders.php`). E-Shipment's check asks the same number, also under "Do Not Use"; its refusal says to add the number to the order.
- The API's order: `tax_number` and `tax_office`, '' for none, in every answer of `api_order_present()`, so in the MCP tools too. No route takes them: `POST /orders` keeps the contact card's as it completes, `POST /orders/{id}` changes the status and the note only.
- Webhooks `order.created` and `marketplace.order.imported`. The erasure empties both fields in the queue (`pg_privacy_webhook_fields()`). The other order events carry the id alone: read `GET /orders/{id}`.

## Which id does a renewal's VAT check ask about when the first order and the card differ?
- The id the subscription runs on, then the order's own number, then the card's; an ended id comes last. The card stays in the list because a customer gives a new id there (My Account), and that has to stop the tax. It is left out when the order names another person without a company (`subscriptions-renewal-other-person.md`).
- A renewal sold under another id than the first order's writes that id as its tax number and drops the office: before, one paper named two companies' numbers.

## What names no tax number of an order, or keeps the card?
- No number today, so nothing was moved: the buyer's receipt, View order and mails, the packing slip, `order_invoice_print.php`, ShipWorks, the Xero and QuickBooks sync, `GET /storefront/customer/orders/{number}`, the Workspace flow's order fields. iyzico's identity number is the order's first custom field.
- The ERP's invoice and delivery note print the ERP account's number as issued (`erp/erp-order-tax-number-difference.md`).
- The card on purpose: a contact's own screens and My Account, the checkout's first fill, Create Order's customer search, a merge of contacts.

## Which test covers it?
- `tests/order_tax_number_readers_test.php`.
