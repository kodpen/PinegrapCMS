---
name: assistant-chains-census
description: Start file of the census of assistant chains by area (returns, quotes and invoices, payments, bookings, forms, customers, products, content): what a chain could call today and what is missing
---

## What is the census for?
- An assistant's chain (`plans/assistant-chains.md`) is several actions on one record behind one press. For each chain of `plans/assistant-chains-list.md` that is not an order's, this census names the function the screen calls, whether it runs without the screen, what it refuses, what it mails, whether it can be taken back, the right it asks for, and the kind and action in `ws_change_types()`.
- Every line was read in code on 2026-12-26, not tried: a finding, not a rule. The step that builds on a line tries it first (`workflow/memory-finding-confirmed.md`).

## Which file holds which chain?
- `assistant-chains-census-returns.md`: a return accepted, a return received, a mail that asks for one.
- `assistant-chains-census-invoices.md`: a quote accepted, an invoice without an order.
- `assistant-chains-census-payments.md`: a payment against an invoice, late payers, the statement.
- `assistant-chains-census-bookings.md`: confirm, move, cancel.
- `assistant-chains-census-forms.md`: a submission taken in, a paid form.
- `assistant-chains-census-customers.md`: a wholesale customer welcomed.
- `assistant-chains-census-products.md`: put on sale, end of season, a gift card.
- `assistant-chains-census-content.md`: a post or a page.

## What do all areas share?
- Almost every action has a function that runs without its screen. What stands only on the screen is the check before it (somebody answered meanwhile, the amount the page showed) and the log line.
- The functions ask no right: the step asks the screen's, an ERP step the ERP's with `write`, a receipt also `cash`.
- A writer `ws_change_write_<kind>()` answers `ok`, `error`, `id`; a create gives the new record's id.
- Some functions mail by themselves (a return's decision and label, a booking's move, an order marked paid, an invoice with automatic mail on, stock for those who wait). A mail step after one of them writes twice.

## Can a step name the record a step before it makes?
- Hardly. `new:<name>` (`includes/workspace/change_new.php`) is taken by fields of type `ids` alone and only for the kind the field holds: a product's groups, a group's products, a contact group's members, a campaign's contact groups, a quote's account. A change's own `id` and fields of type `int` (`contact_id`, `page_id`, `product_id`) want a stored number.
- So a chain whose next step works on the record just made (a quote and its invoice, a draft and its publishing) needs this of the engine first.

## Which chains need no new action?
- A booking's confirm, move and cancel are one change each: they mail by themselves.
- A new product on sale with stock and groups: one `product` create.
- End of season: price, offer, campaign draft, three changes on records of their own.

## Which need one?
- Returns: open, label, return invoice. Quotes and invoices: everything after the draft. Payments: everything. Forms: the reply, the contact. Customers: the link, the prices, the login. A gift card: its mail. A post: a stored post's picture.

Related: docs/memory/workspace/assistant-reach-census.md, docs/memory/workspace/agent-risk-tiers.md
