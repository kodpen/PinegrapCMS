---
name: decisions-made-product-492
description: Decisions made, product part 492 (2026-12-31, owner poll 13808): on a site without a billing page the Order Preview asks the buyer's missing details itself, before the cut
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-491.md`.

## What does a shop without a billing page ask its buyer? (owner, 2026-12-31, poll 13808)
- How it came up: such a site sells from its Order Preview and asks the buyer for no name, e-mail address, phone or address. On a sandbox a 50.00 cart of goods not shipped was sold with 0.00 tax where the billing page takes 4.13.
- The ways offered: the Order Preview asks what is missing, before the cut (recommended); the same after the cut; no form is written and such a site does not take an order that needs the details.
- Owner: "Önizleme sorsun, kesimden önce".
- Decided: only on a site without a billing page, the Order Preview asks the name, the e-mail address, the phone and, where it is needed, the address. The tax is right and the payment services get the buyer's details. Nothing changes on any other site.
- When the address is needed, which fields are required and where the block stands: architect (2026-12-31), `commerce/order-preview-asks-billing-screen.md`.
- Running sites: a site that sold from its Order Preview without asking anything now asks its buyers these details before the order is placed.
