---
name: api-walks-left-untried-hunt
description: The lines the December hunts of the Site API, storefront API, webhooks and MCP named and did not walk, run on a sandbox (2026-12-28): what came out, what was fixed, what is still untried
---

## What was walked?
- The "left", "only read" and "not tried" lines of the hunts that landed 15 to 25 December, and of younger ones those on the storefront API, webhooks and MCP. Younger Workspace, canvas and assistant lines are another walk's (PR #22922).

## What was fixed (PR #22893)?
- "A 500 after the order was written" (`api-developer-first-week-hunt.md`): the retry with the same key made a second sale, gift card, store credit, transfer, receipt, expense or cheque (`api-idempotency-written.md`).
- One failing item ended `POST /products/inventory`, whose retry adjusted the items before it again (same file).
- "`output_error()` prints an HTML page to the Site API and MCP" (`database-briefly-unreachable-hunt.md`): a failed query answers JSON 500 (`failed-query-answer.md`).
- "The queries never ran" (`api-lead-journey.md`): a customer's journey repeated an entry when a visit came between two pages.
- One null field sent alone to every update route: about 45 routes kept the old value and answered as if done (`api-null-in-an-update.md`).

## What read clean, by real calls?
- Storefront: a price agreed with a customer's account (cart joined to the customer, checkout, placed order all at it); a product with a form and a dated ticket refused as `unsupported_cart`; a ticket already in a cart taken out of it with a `reservation_changed` message (`api-storefront-cart-account-hunt.md`, `api-storefront-checkout-hunt.md`).
- Storefront: a guest's and a signed-in shopper's order from the first line to the confirm, sent twice; address book, orders, returns and withdrawal of a signed-in shopper.
- Lists: 481 combinations of list and filter, page by page, nothing skipped or repeated. `GET` lists that count rows instead of holding a place: only the journey among those whose rows move.
- PATCH of one field on the update routes: only that field changed. A dry run of 367 writing routes wrote nothing.
- Webhooks: twelve events sent once each while two runs of the job overlapped, with the new state (a local receiver).
- MCP: 181 read tools without arguments against the same GET, the same answer but for `privacy_inventory`, whose length was the same and whose difference was not looked into; refusals name the field; an update of one field; a stock change whose query fails on a held row answers a JSON error, changes nothing, and the next call goes through.
- Orders with variants, exchange orders, transfers, cart quotes, key codes, events and bookings; the ERP's money chain.

## What is known and stays?
- A failure inside the write itself, halfway through completing an order, is not covered: only what fails after it.
- A connection lost for good leaves the key held up to 300 seconds; a retry in that time is 409.
- MCP has no key of its own: a repeated tool call is a second call.
- `PATCH /files/{id}` with a description alone moves `uploaded_at`.
- `PATCH /users/{id}` does not take the `permissions` object that its GET answers; the refusal names it.

## What is still untried, and why?
- A live carrier rate, a Givex balance, real payment, mail, SMS and model services: outside services.
- IIS and MariaDB replicas: no such server at hand.
- The making of a shipping label that fails after the carrier gave it; a deposit of a booking; the refund of a cancelled order as store credit.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/api/api-idempotency-key.md
