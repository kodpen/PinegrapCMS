---
name: decisions-made-schema-107
description: Decisions made, schema part 107 (2026-12-24, polls 484 and 486), owner: an order keeps its own tax number and tax office; a set's part keeps its product form answers
---

## Where are the rules and the other parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-schema-106.md`.

## Does an order keep the buyer's tax number itself? (owner, 2026-12-24, agent channel poll 484, message 7592)
- Read in code first: `orders` holds `vat_id` (the EU id checked against VIES) and no tax number; an invoice read the number and the tax office from the contact's card, so a card corrected later changed what an old order's paper shows, and a buyer with two companies had one number.
- Owner (2026-12-24, poll 484): "Evet, sipariş kendi numarasını saklasın". Not chosen: no column, the newest order overwrites the card.
- Schema (architect's shape): `orders.tax_number` VARCHAR(20) NOT NULL DEFAULT '' and `orders.tax_office` VARCHAR(100) NOT NULL DEFAULT '', the widths of `contacts.tax_number` and `contacts.tax_office`. `orders` is a released table: a migration step of the open version, in `baseline.sql` too.
- One reader answers "the order's, else the card's"; every paper, export, the ERP and the API ask it. An order placed before the step is filled once with what its screen shows that day.
- `vat_id` stays what it is, the id checked against VIES; the ERP compares the order's number.
- It is the 12th turn on the migration file.

## Does a set ask the product forms of its parts? (owner, 2026-12-24, agent channel poll 486, message 7616)
- Read in code first: a product's form (engraving text, a size, a name) was asked only when the product itself was in the cart; as a part of a set nothing was asked, and `form_data` could not say which part an answer belongs to.
- Owner (2026-12-24, poll 486): "Evet, sorulsun ve parçasıyla saklansın". Not chosen: no schema, the product screen warns that a part's form is not asked.
- Schema (architect's shape): `form_data.part_product_id` INT UNSIGNED NOT NULL DEFAULT 0, no index (the rows are read by order item). `form_data` is a released table: a migration step, in `baseline.sql` too. 0 is an answer of the line's own product.
- Asked in both carts and both Express Orders; shown with its part on every view of a placed order (order pages, e-mails, packing slip, the API).
- An order placed before the step whose set has a part with a form and is not shipped yet shows one line on View Order: the part's form was not asked.
- It is the 13th turn on the migration file.

Related: docs/memory/release/open-version-creates-last-shape.md, docs/memory/commerce/product-bundle-parts-told.md
