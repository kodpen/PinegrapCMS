---
name: decisions-made-schema-107
description: Decisions made, schema part 107 (2026-12-23 and 2026-12-24, polls 412 and 450), owner: a customer's return and cancel are switched on Site Settings, off at first; a return line keeps which pieces
---

## Where are the rules and the other parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-schema-106.md`.

## Where does a shop let its customers ask for a return or cancel an order? (owner, 2026-12-23, agent channel poll 412)
- Owner: "Ayar ekranına gelsin, kapalı başlasın". Two switches on Site Settings › E-Commerce instead of two constants in `data/config.php`; off on a new site.
- A running site keeps what its file said: a constant that is true at the upgrade is copied once (step 11.0.381). From then on the switch decides.
- Two rows of `config_text`, no column: the `config` table is full. The other cancel constants stay in the file.

## Is it stored which of several personalised pieces comes back? (owner, 2026-12-24, agent channel poll 450, #19160)
- Owner: "Sütun eklensin". `order_return_items` gets `pieces` (TEXT, NULL: not said). Read and written by `commerce/order-returns-pieces.md`.
- The customer has to say it when fewer pieces come back than are left; staff may leave it open.

Related: docs/memory/commerce/order-returns-customer.md, docs/memory/commerce/order-cancellation-config.md, docs/memory/release/open-version-creates-last-shape.md
