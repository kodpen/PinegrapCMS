---
name: customer-other-language-after-order-hunt
description: Bug hunt (2026-12-23) of what reaches a customer who reads another language than the shop after the order: texts, invoice, tickets, password and privacy mails, by staff, the job or the site
module: sms_messages, whatsapp_messages
---

## Which language does each message after an order speak?
- A message about a placed order takes the language the customer checked out in (`pg_order_mail_lang()`), whoever sends it: a member of staff with the panel in Turkish, the general job, or a payment service's message.
- A message to a person whose language nothing keeps takes the site's source language (`pg_site_lang()`).

Related: docs/memory/core/reader-language.md, docs/memory/commerce/order-mails-language.md
