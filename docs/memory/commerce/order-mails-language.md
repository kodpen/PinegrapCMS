---
name: order-mails-language
description: The language of a cancelled order's e-mail and of the four return e-mails, the customer's own request, orders that keep no language, and a figure's marks per language (#18827)
module: ecommerce, returns
---

## Which language does a cancelled order's or a return's e-mail speak?
- The cancellation (`_send_order_cancellation_email()`) and the return e-mails (`pg_return_send_request_mail()`, `pg_return_send_decision_mail()`, `pg_return_send_label_mail()`, `pg_return_send_refund_mail()`): `pg_order_mail_lang()`, the language the customer checked out in. Subject, reasons, carrier, amounts and the products' names (`pg_return_mail_lines()`) are worded inside it.
- An order that keeps no language (`pg_lang` null or empty, or no `legal_acceptance`: one from before #19306 that did not go to a payment service, a subscription's renewal from before #19634, one made in the panel, through the Site API or at the counter): the site's source language.
- A return the customer asks for on the site (`order_returns.source` `customer`): its request e-mail goes through `pg_site_lang($build, true)`, the page they asked from. One recorded by staff or an application takes the order's.
- The cancellation reads `legal_acceptance` itself: its caller's row does not carry it.
- `email()` runs after the language is let go, so the answer to staff and a failed delivery's log line keep the request's own.
- The symptom (#18827): all five came in the language of the request that sent them, Turkish from a Turkish panel for an order placed in English.

## How are the amounts written?
- `pg_number_separators()` keeps the decimal and thousands marks per language, so an amount has the marks of the language held ($1,234.50 in English, $1.234,50 in German and Turkish).
- It kept one pair a request: the first language asked won, so a mail showed the panel's marks, or the panel's figures and `pg_parse_amount()` ("12.500") took the mail's afterwards.

## Tests
- `tests/order_mails_language_test.php`.

Related: docs/memory/commerce/customer-other-language-after-order-hunt.md, docs/memory/core/reader-language.md, docs/memory/commerce/order-returns-panel.md
