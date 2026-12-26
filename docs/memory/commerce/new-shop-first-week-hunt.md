---
name: new-shop-first-week-hunt
description: Bug hunt of a new shop's first week (2026-12-25, #20559) in Romania, Canada, the Emirates and Türkiye, from the installer to the first paid, shipped and invoiced order: start values at every door
module: organization_address, launch_journey, transfer_buyer_account, country_words
---

## What was walked?
- Four sandbox shops installed by the wizard in a browser of their country with the Online Store template, and four by the command line (`PG_INSTALL_DESIGN=later`): their settings rows were equal but for host name, site name and maintenance mode.
- In each: mail server, payment, a guest order by bank transfer, payment received, shipped, delivered, the ERP switched on, a bank account, the first invoice and its PDF; Canada's zone, method and three provincial tax zones by hand.

## What was fixed?
- The first invoice was issued without the shop's address and tax number, nothing said so, and an issued PDF is kept as it was. The order's Invoice step warns and leads to Organization (`pg_invoice_seller_gaps()`); the tax number only on an order with tax. The button stays.
- The designed checkout, which every design template has, offered "Offline Payment" without the bank: `transfer-buyer-bank-account.md`.
- With a mail server set for system e-mail the shipping e-mail still left by PHP `mail()` and failed; the set-up card called E-mail sending fine. It says so now; the way stays the administrator's choice (`core/mail-campaign-way.md`).
- An invoice in the Emirates was headed "INVOICE": `invoice-title-by-country.md`.
- The ready flow mails read "your order Order #1003" (`{{record_title}}`); they take `{{trigger.order_number}}`. Flows saved before keep their text.
- ERP papers wrote "Dubai, Dubai"; a state named as its town is written once where the country has no order of its own.

## Are a new product's start values the same at every door?
- Yes, in all four shops: Create Product, Import Products and the Workspace's product writer (quick create and proposals both use it) store taxable, shippable, commissionable, quantity 1 and every zone; a gift card untaxed and not shipped. Enabled and selection type differ as `new-product-defaults.md` says.

## What read clean?
- Region, currency, tax name, states and time zone of each country; no United States row in Türkiye. The zip code's star by country, both addresses. Warnings for a missing zone, method, tax zone and overlapping tax zones. "Order Shipped" turned into a flow at the first tick, one mail an order. Order, payment and shipping mails in the site's language. Provincial tax. A delivery date of today marks the parcel delivered.

## What looks like a fault and is not?
- The checkout's newsletter box starts ticked: owner, 2026-10-28 (issue #2431).
- An invoice of a paid transfer order stays open until a receipt is recorded: "Automatic receipts" is off by default.

## What is left?
- Issues: "Only on specific orders" is not kept by the designed checkout; a bank account without an IBAN (#20607, [[bank-account-without-iban]]); the recipe "Thank, then ask for a review" counts from the order, not the delivery; the dashboard counts the template's sample posts as forms waiting for an answer.
- View Order prints "Dubai, Dubai": the panel's writing keeps the state on purpose (`pg_address_own_writing()`).

## What was not tried?
- `POST /products` by a call (the sandbox has no HTTPS; its row is the shared one), the Workspace's quick create drawer and an assistant's own proposal, the site in Arabic, a review mail as sent (its wait is seven days), a card payment, a real mail server.

Tests: `tests/erp_order_flow_test.php`, `tests/transfer_buyer_account_test.php`, `tests/launch_journey_test.php`, `tests/country_words_test.php`, `tests/workspace_flow_quick_words_test.php`, `tests/erp_address_country_test.php`.

Related: docs/memory/platform/install-overview.md, docs/memory/commerce/central-eastern-europe-shop-hunt.md, docs/memory/commerce/latin-america-gulf-shop-hunt.md
