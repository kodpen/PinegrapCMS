---
name: customer-other-language-after-order-hunt
description: Bug hunt (2026-12-23, #19306): the language of the texts, line mails, tickets, invoice mail and password reset a customer who reads another language gets after the order; what was left
module: sms_messages, whatsapp_messages, order_completion, form_mails
---

## Which language does each message after an order speak?
- A message about a placed order takes the language the customer checked out in (`pg_order_mail_lang()`), whoever sends it: a member of staff with the panel in Turkish, the general job, or a payment service's message.
- A message to a person whose language nothing keeps takes the site's source language (`pg_site_lang()`); one to staff the panel's (`pg_staff_lang()`).

## Where does an order's language come from?
- `orders.legal_acceptance` (`pg_lang`). It was written only on the way to a payment service, so a bank transfer, a card charged at once or an order with nothing to pay kept none, and every later message was in the source language.
- `pg_order_complete_keep_language()` writes it at completion, from the visitor's own request, before the webhook, the texts and the receipt. On an order that already has the JSON only `pg_lang` moves; the evidence (types, address, time) stays. An order in the source language gets nothing written.
- A renewal order and a payment message's completion are left as they are.

## What did the hunt fix?
- The order's SMS and WhatsApp fields and the built-in SMS text were in the language of whoever pressed the button (`pg_sms_message_order()`, `pg_sms_order_message_queue()`).
- An order completed by a payment service's message sent the tickets, the gift cards, a product's page, a product form's answer and the reward in the source language. They run in the order's language, their pages go through `pg_tr_email()`, and a subject is translated before the customer's values are filled in.
- A form's e-mail to the administrator (`form_mails.php`, and a product form's in `order_completion.php`) took the sender's language for its subject, fields and dates; only the page was held. All of it is built in `pg_staff_lang()`.
- The covering e-mail of an order's invoice ([[erp-invoice-mail]]); the "profile ended" e-mail of `recurring_payment_job.php`; "Password Reset" from Site Users ([[admin-new-account-email-link]]).

## What read clean?
- The cancellation and return e-mails, a support answer, a form reply, the password request on the site, form subscriptions.

## What was left?
- A renewal order keeps no language, so its receipt and later messages are in the source language.
- The answer to a personal data request and its "Send a new link" are in the panel's language: the request keeps no language, and staff write the answer.
- A stored custom template (SMS, invoice covering text) is one text for every language.
- An ERP quote's e-mail is in the request's language: an account keeps none.

Tests: `tests/customer_other_language_after_order_test.php`.

Related: docs/memory/core/reader-language.md, docs/memory/commerce/order-mails-language.md, docs/memory/commerce/order-legal-documents-language.md
