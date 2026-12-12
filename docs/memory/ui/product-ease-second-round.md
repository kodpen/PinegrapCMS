---
name: product-ease-second-round
description: Product screen, second ease round ES6 (#15211): Barcode panel title, Details folded, quantity choices apart, send_to_page kept, what was not verified
---

## What did ES6 change?
- Edit Product's side barcode panel is titled "Barcode"; "Edit Template" is a link under its buttons. The Description card keeps Full Description open and folds Details (809 to 520 px at 1440). Where each part stands: `product-ease-round.md`.
- The Product Form's and the Submit Form / Add Comment quantity choices sit apart, each under "When a customer buys more than one": `product-quantity-groups.md`.
- Fault met: the Product Form's "Quantity Type" was a bare label over radios; it is a fieldset legend now.
- A kept screen: it landed after the owner saw the pictures (`look-kept-screens.md`, `workflow/decisions-made-product-217.md`).

## What did the architect answer for it?
- Architect (2026-12-12): `send_to_page` stays stored while private access is off, so the choice comes back when private access is switched on again.
- Architect (2026-12-12): the two quantity choices are two things, read apart by the cart and Express Order; both keep their defaults and each label does not repeat its group.

## What was not verified?
- Firefox with CKEditor inside the closed Details fold: only Chromium was run.
- A product with a filled Details on a real site: covered by `pg_pb_rich_text_filled()`'s test and a typed value on the sandbox.

Related: docs/memory/ui/product-ease-round.md, docs/memory/ui/product-quantity-groups.md, docs/memory/ui/panel-ease-round-rules.md
