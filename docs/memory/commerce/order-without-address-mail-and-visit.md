---
name: order-without-address-mail-and-visit
description: What an order's completion does when the order has no billing address, e-mail address or name: the form's submitter e-mail, the visit's place, the log line (#23849)
module: order_completion
---

## What does the completion do with an order that has no billing address?
- An empty value counts as "not known": nothing is mailed to it and nothing kept is overwritten with it. A guest's order sent from the Order Preview holds none where the site has no billing page, so this stays needed whatever the preview asks.

## Who gets the e-mail of a form an order line creates?
- `pg_order_form_submitter_addresses()`: the billing address, then the line's watcher, each only when it is not blank. Before, an e-mail was made for the empty address, failed with "The message has no recipient" and the store got an "Email delivery failed" message (#23849, PR #23871).
- The administrator's e-mail goes as before, with an empty reply-to.

## What does the visit keep?
- `pg_order_visit_place()`: city, state, zip code and country of the billing address, written all four together; with none of them the visit keeps the place `init_tracking()` gave it. `order_completed` and the total are written either way. Before, all four were emptied and the visit left the reports by country and city.

## What else took an empty value?
- `pg_order_complete_announce()`: the log line read "(1001, $10.00,  , )". `pg_order_complete_customer_text()` names only what the order holds.
- `pg_account_opening_order_mail()` (a site that does not say whether an address has an account): a guest's order whose membership or access waits made an e-mail for the empty address.

## Which neighbours read clean?
- The product's e-mailed page, the reward page and the tickets' e-mail return for a blank address; the receipt makes the store's copy (`pg_order_receipt_copies()`).
- `pg_order_complete_abandoned_campaigns()` compares recipients with the empty address, but an `order_abandoned` campaign is only made with an address.
- `pg_order_affiliate_rate_of()` and `pg_offer_customer_orders_sql()` leave an empty address out.

## Was it tried?
- `pg_order_complete()` on a sandbox, before and after: no address, no address with a watcher, a full address. A site already running keeps the visits it emptied: what they had is not known.

Tests: `tests/order_completion_test.php`, `tests/account_opening_test.php`.

Related: docs/memory/commerce/order-without-billing-page-hunt.md, docs/memory/commerce/order-completion-after-lines.md
