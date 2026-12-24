---
name: order-campaign-mails-language
description: The language of the automatic campaign e-mails about one order (shipped, delivered, review request, abandoned cart) or a subscription, caller by caller; how they write dates and amounts
module: mail, subscription_renewal
---

## Which language does an automatic campaign e-mail about an order speak?
- The language the customer ordered in (`orders.legal_acceptance`), else the visitor's own page, else the site's source language; never that of the staff, the API call or the job that caused it.
- `create_auto_email_campaigns()` holds it itself (`pg_auto_campaign_lang()`), so a caller cannot forget it. It covers the page, its links (`/de/`), the footer and, in the refresh of a waiting mail, the present text.
- The "Update email preferences or unsubscribe" line the send adds to plain text follows the order too (`pg_auto_campaign_preferences_label()`).
- The Site Log lines stay in the panel's language.
- The symptom (#19948, #19942): a German order's "Order Shipped" mail came as an English page with a Spanish footer from a Spanish panel.

## How does a caller word its fields?
- Pass `fields` (and `data`) as a closure that returns the array: it runs inside the order's language. An array still works, but its words are in the language of the caller.
- The language is let go when a builder throws; no `email()` runs inside it.

## Which callers name an order?
- `update_order.php` (shipped), `pg_shipment_delivered()`, `pg_review_request_start()`: closures. The review request's product names and links follow too.
- `job.php` (order abandoned): was in the job's; its one field is the order number.
- `order_completion.php` (completed, product ordered, calendar event reserved, custom form submitted): right on the customer's own page, wrong when a payment service's message completed the order; now right.
- `subscription_renewal.php` (`pg_subscription_mail_send()`): fields and data are closures; the order is named by the rule below.

## Which language does a subscription e-mail speak?
- `pg_subscription_mail_order_id()`: the renewal order of a `renewed` event; for an event with no order (failed, card address, cancelled, price notice) the subscription's last renewal order, else its first. One that keeps no served language gives way to the first.
- Who caused it does not count: the job, a renewal by hand, the customer's own cancel, a cancel by staff or the API. A pause sends no mail, only the webhook.
- The product's name, the reason of a price change and the card update link (`pg_lang`) follow; the currency stays the subscription's.

## How are a date and an amount written in these e-mails?
- `prepare_form_data_for_output()` writes a `date` / `date and time` field in the form of the language held (`pg_tr_locale('date')`), and names the months and days of a `%%format%%` in it; with no language held (a form, a panel screen) nothing changes.
- An amount: `pg_money_figure()`, the held language's marks and the currency's own decimals (JPY none), the new price of a price notice included.

## Which callers name no order and keep the request's language?
- `custom_form.php` and the contact group's form mail in `mail.php`: the visitor's own page.
- `booking_messages.php`: holds the booking's language itself.
- `store_credit_mails.php`: fields in the site's language, footer in the request's.
- `email_campaign_send.php` (campaign sent), contact group joined: no order.

## What can a shop with customers in several languages do today?
- Send a page: its translations are used, one profile for all languages. The profile's subject and its plain-text body are one text, the shop's own, with no translation.

## Why are links to a field kept aside from the translation?
- `pg_tr_email()` turns `href="^^tracking_url^^"` into a path (#19949); `pg_auto_campaign_page_translated()` masks them.

## Tests
- `tests/order_campaign_mails_language_test.php`, `tests/subscription_mails_language_test.php`.

Related: docs/memory/commerce/order-mails-language.md, docs/memory/core/reader-language.md, docs/memory/core/campaign-waiting-present-text.md
