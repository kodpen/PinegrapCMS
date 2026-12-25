---
name: order-cancel-reason-language
description: The reason printed in a cancelled order's e-mail: a sentence of the software's own is said in the buyer's language, a typed one stays as typed, the order's record keeps the panel's
module: ecommerce
---

## In which language does the buyer read why their order was cancelled?
- A reason the software words itself is handed to `process_order_cancellation()` as a closure that builds it with `lang()`. It is built twice: in the panel's language for the order's record, the Site Log, the payment service and `order.cancelled`, and inside `pg_order_mail_lang()` for the e-mail.
- A reason somebody typed (staff, the buyer, an application's `cancellation_reason`) is handed over as text and stays as typed everywhere. Only a `Closure` is run, so a typed word that is also a PHP function's name is still text.
- `pg_order_cancel_reason_text()` reads both and cuts at 500 characters.

## Which callers hand over a sentence of their own?
- View Order, a refund of the full amount ("The full amount was refunded."; the shop's typed message follows it untouched), the job's unpaid bank transfer, the API without `cancellation_reason`, a Workspace change without one.
- The marketplace sync keeps its plain text: a marketplace order's buyer gets no e-mail from the shop.

## What was the symptom?
- A German buyer of a shop with a Turkish panel read the e-mail in German with its reason in Turkish: only the words around the reason were built in the order's language.

## What stays in the panel's language?
- `orders.cancellation_reason`, so the buyer's own order page and the printed order show the stored sentence. The transfer wait (`transfer_cancel_wait.php`) finds its own cancellations by that text.

Related: docs/memory/commerce/order-mails-language.md, docs/memory/commerce/order-cancellation-flow.md
