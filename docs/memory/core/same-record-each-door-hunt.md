---
name: same-record-each-door-hunt
description: Bug hunt (#23446) of one record made, changed and deleted through each of its doors and compared column by column: what differed and was mended, what reads clean, what was left
---

## What does this hunt ask?
- Whether a contact, a product, an order, a calendar event, an ERP account and invoice, a submitted form, a gift card or an offer is stored the same, and is followed by the same, through its panel screen, an import, the API, a Workspace record change and the site. Rows were compared column by column on a sandbox.

## What was fixed (#23446)?
- A product whose access columns are not set gives no access when its pre-order comes out: `commerce/preorder-file-opens-on-its-day.md`.
- A product file stored a minimum quantity above the maximum: `commerce/product-import-row-refusals.md`.
- The API and the Workspace gave an ERP account a country that is none, and Edit Account then saved another one: `erp/erp-account-country-rules.md`.
- A Workspace event without an end ended as it started, and its own screen refused to save it: `workspace/assistant-agenda-cards-hunt.md`.

## What reads clean?
- Contacts: made, changed and deleted by panel, API, Workspace and import. Opt-in, "through the API" events and phone duplicates differ on purpose.
- Orders: a counter sale and `POST /orders` share `pg_local_order_complete()`; cancelling by panel, API and Workspace leaves equal rows, puts the stock back once and sends the same events.
- Products: a taken code, a negative price, stock or weight, a tax rate of 150, an unknown country of origin and a bad HS code are refused by every door; an odd GTIN and a compare-at price below the price are taken by every door.
- ERP invoices: the draft, its issue, the refusals and the closed period. ERP accounts and calendar events apart from the above.
- Submitted forms (site, panel, API), gift cards and offers.

## Which differences are on purpose?
- `enabled` and the selection type of a new product: `commerce/new-product-defaults.md`. An import sends no mail and folders, groups and attributes it makes leave no audit line. Submitted forms name their source: `api/form-submitted-source.md`.

## What was not walked?
- Tasks, pages, bookings, automation flows as a door of their own, and orders from marketplaces.

Related: docs/memory/core/contact-identity-doors.md, docs/memory/commerce/new-product-defaults.md
