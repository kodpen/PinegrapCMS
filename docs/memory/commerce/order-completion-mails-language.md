---
name: order-completion-mails-language
description: The language of the e-mails an order's completion, a counter sale and a form send to the customer (receipt, gift card, product page, product form's copy, reward, form sender's copy); where it is held
module: order_completion, form_mails, form_payments, local_order
---

## Which language does an e-mail made at the completion of an order speak?
- The one the customer read the site in: the order's (`orders.legal_acceptance`) or their own translated page; else the shop's own language (`pg_tr_source_language()`), never the panel's.
