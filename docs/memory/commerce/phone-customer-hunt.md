---
name: phone-customer-hunt
description: Bug hunt of a customer without an e-mail address who shops by phone (2026-12-23): search by number, shipment notice, MailChimp; what read clean, what is left
module: sms, order_ship_mark, mailchimp_sync
---

## What was fixed (PR #19073)?
- Pickers did not find a person by phone number: Create Order's customer box, New cart quote, the ERP account form's contact search, the ERP accounts list and pickers, Pinegrap AI's customer search. They compare digits only, however the number is written: `pg_phone_search_or_sql()`; the row shows the number found: `pg_phone_search_shown()` (`includes/fn/sms.php`).
- An ERP clerk without the contacts right still searches names and companies only (`ui/erp-contact-search-rights.md`).
- `POST /orders/{id}/shipment` and the Workspace's "Mark as shipped" card said the customer is told by e-mail when the order has no address (`pg_order_ship_mail_address()`).
- The MailChimp sync posted orders without an address and stopped at them (`pg_mailchimp_customer_sendable()`).

## What read clean?
- Automatic campaigns, abandoned-order mails, cancellation, return and store credit mails: none is sent or counted without an address.
- Offers for new or returning customers, opt-out carried between contacts, account made from an order: an empty address never matches another person's.
- Customer value and rhythm: an order without an address is counted under its contact (`c<id>`), not together with others.
- The ERP's invoice, quote and reconciliation mails ask for an address where one is missing; the overdue SMS does not depend on it.

## What is left?
- A counter sale keeps the buyer's name but not the phone, so the order list does not find it by number. Writing it would also start SMS surveys and flows for counter sales: a product decision, not a plain fix.
- The ERP account form's contact search finds by phone, but its rows do not show the number and its placeholder does not name it (`includes/erp/account_form.php`; `erp_contact_search()` already answers `phone`).
- The Workspace's tags for ERP accounts and cart quotes do not search by phone (`includes/workspace/refs.php`), and its new customer form refuses a phone number alone, which the contact list accepts.

Tests: `tests/phone_customer_hunt_test.php`, `tests/api_orders_ship_test.php`, `tests/workspace_change_order_ship_test.php`, `tests/mailchimp_sync_hunt_test.php`, `tests/erp_contact_search_rights_test.php`.

Related: docs/memory/core/address-written-differently-hunt.md, docs/memory/commerce/only-required-fields-hunt.md, docs/memory/core/contact-merge-hunt.md
