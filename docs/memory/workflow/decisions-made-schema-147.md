---
name: decisions-made-schema-147
description: Decisions made, schema part 147 (2027-01-01, owner poll 14443): subscription_events gets an index on order_id before 2026.11.0 is out (#24152)
---

## Where are the rules and the other parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-schema-146.md`.

## Does subscription_events get an index on order_id? (owner, 2027-01-01, poll 14443)
- Before: which subscription an order renews was found by reading every subscription event of the shop, and the hourly opening of pre-orders asks it once an order (#24152).
- How it came up: a hunt of a large shop's queries.
- The ways: the index now, recommended by the architect; or none, and the limit is written down with its figures.
- Owner (2027-01-01): the index is added, before the version is out. Reason: subscriptions first ship with 2026.11.0, so no installed site has old rows and now is the cheapest moment.
- Decided: `idx_order (order_id)`. It stands in the step that creates the table and in `baseline.sql`, with a catch-up step for databases that ran the earlier shape (`release/open-version-creates-last-shape.md`).
- Running sites: no row is changed.
- Built by #24158; figures: `commerce/subscription-events-order-index.md`.

Related: docs/memory/workflow/decisions-made-schema-146.md, docs/memory/commerce/subscription-events-order-index.md, docs/memory/release/open-version-creates-last-shape.md
