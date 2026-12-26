---
name: order-completion-mails-language
description: The language of the e-mails an order's completion, a counter sale and a form send to the customer (receipt, gift card, product page, tickets, reward, form copy); where it is held
module: order_completion, form_mails, form_payments
---

## Which language does an e-mail made at the completion of an order speak?
- The one the customer read the site in: the order's (`orders.legal_acceptance`) or their own translated page; else the shop's own language (`pg_tr_source_language()`), never the panel's. Built-in words, dates, amounts and country names alike.
- The symptom (#20179): with a Turkish panel and a German shop the receipt came as "Bestellbeleg #…" over "Sipariş Numarası"; only the subject asked for the source language.

## Where is it held?
- `pg_order_complete()` holds a kept language with `pg_tr_in_language()`, which holds nothing for the source language. So each builder of a customer's e-mail runs in `pg_site_lang($build, true)`: a language already held or the page's own stays, else the source language.
- Held so: the receipt, the tickets' e-mail, the gift cards, the product's page, the copy of a form the product creates, the reward's page. A new e-mail to the customer goes in the same way.
- The hold is round the e-mail, not round the completion: the form record, comments, stock and log lines beside it are read by staff. A log line goes through `pg_log_lang()`, the administrator's e-mail through `pg_staff_lang()`.
- A counter sale calls the same builders, so its e-mails are in the shop's own language, as the later e-mails of that order are ([[order-mails-language]]).

## Which language does a form's copy to its sender speak?
- At submit the page's, else the source language. Sent by the payment of the form's fee (card, payment message, staff recording it): that order's (`pg_order_mail_lang()`, the `order` key of `pg_cf_form_mails_send()`).
- The order of a form's fee or a booking's deposit keeps the page's language when it is written (`pg_form_payment_order_language()`, with "no document shown" in every language). Before (#20476) its row had none, and the payment recorded at the desk sent a French sender the confirmation in the site's own language.

## Why does a link drawn in the source language stay at the root?
- While a language is held `pg_tr_active()` is true for the source language too, so links went to `/de/…`, an address that does not exist. `pg_tr_prefix_path()` leaves a path as it is for the source language's prefix.

## Which callers of `pg_tr_in_language()` pass an empty language and are right?
- The receipt settings of a payment message and of a renewal: a stored built-in subject is worded again by `pg_order_receipt_subject()` when the receipt is built.
- The legal documents' copies: drawn as the checkout page showed them.
- `campaign_present_text.php`: served languages only, and `pg_site_lang()` for an empty one.

## What was left?
- Texts typed into a designed e-mail page are translated only in a request that has a page language; one sent by a payment message or by staff has the built-in words and the texts from the database in the order's language.

Tests: `tests/order_completion_mails_language_test.php`.

Related: docs/memory/core/reader-language.md, docs/memory/commerce/order-receipt-empty-subject.md, docs/memory/designer/custom-form-mails.md
