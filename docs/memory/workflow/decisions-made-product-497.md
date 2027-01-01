---
name: decisions-made-product-497
description: Decisions made, product part 497 (2027-01-01): a subscription changed to another product closes the earlier product's folder at the first charge with the new product
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-496.md`.

## When does the earlier product's folder close once a subscription is changed to another product? (owner, 2027-01-01, agent channel poll, message 14076)
- Before: a folder sold without days was closed by the end of the subscription alone (`commerce/subscription-folder-access.md`, owner 2026-12-28). A change of the product was no end, so a customer who paid one period of a dearer product and then changed to a cheaper one went on using the dearer product's folder while paying for the cheaper one.
- How it came up: a bug hunt of bought access found it on a sandbox. It is not in a released version.
- The ways offered: at the first charge with the new product (recommended); open until the subscription ends, as before.
- Owner: "Yeni ürünle ilk tahsilatta kapansın". Not chosen: "Abonelik bitene kadar açık kalsın".
- Decided: the earlier product's folder stays open for the period already paid and closes at the first renewal that charges the new product.
- It stays open where something else the customer bought gives it, or where the new product gives the same folder.
- A change to a dearer product closes the cheaper product's folder in the same way.
- Not changed: access sold with days, which run out on their own; what the end of a subscription closes; the legacy gateway profiles.
- Architect (2027-01-01), the shape under it: no pass over earlier changes and no new column; the write of the charge closes it, through the function the end of a subscription uses.
- Running sites: nothing changes for them, store-run subscriptions come with 2026.11.0.

Related: docs/memory/commerce/subscription-folder-access.md, docs/memory/workflow/decisions-made-product-415.md
