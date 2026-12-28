---
name: decisions-made-schema-112
description: Decisions made, schema part 112 (2026-12-25, owner polls 503 to 506): the table calendar_event_products, order_items.product_title, exact collation on two address columns, ship_tos.delivered_told_at
---

## Where are the rules and the other parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-schema-111.md`.

## May an event take several products that share its places? (owner, 2026-12-25, agent channel poll 503, message 7832)
- Asked with four choices: the whole plan of eight parts, the core, the shared count alone, not now. Owner: "Evet, tam plan" (`commerce/timed-entry-tickets.md`).
- The table `calendar_event_products`: `id`, `calendar_event_id` and `product_id` (INT UNSIGNED NOT NULL DEFAULT 0), `places` (SMALLINT UNSIGNED NOT NULL DEFAULT 1, the places one piece takes, 0 allowed), `sort_order` (INT UNSIGNED NOT NULL DEFAULT 0); a unique key on event and product, a key on `product_id`.
- `calendar_events.product_id` stays the first kind; an event without rows is read as its one product taking one place. No data step. Two more columns are asked in poll 508.

## Does an order line keep the product's name? (owner, 2026-12-25, poll 504, message 7841)
- Before: a line kept the code and every screen and paper read the product's name of today, so a renamed product changed old orders, delivery notes and invoices issued later.
- Asked with three choices: the column with old lines filled once, the column for new orders alone, a warning only. Owner: "Evet, yalnız yeni siparişler".
- `order_items.product_title` VARCHAR(255) NOT NULL DEFAULT '': the name the buyer saw, in the buyer's language, written when the order is placed and by every other writer of a line. An empty title reads the product's name of today. No data step, no background fill.

## Do the two address columns compare exactly? (owner, 2026-12-25, poll 505, message 7858)
- Before: `mail_bounces.address` and `application_reviewers.email` compared by the table's collation, which takes "josé@" and "jose@" as one, so a block on one address held the other person's mail (the rest compares exactly since #20211).
- Owner: "Evet, tam karşılaştırma". One step turns both columns to `utf8mb4_bin`, type, length and keys kept; no row changes. Upper and lower case stay folded in the code.

## Is it stored that an address was announced as delivered? (owner, 2026-12-25, poll 506, message 7867)
- Before: the first tracked parcel that arrived announced the whole order while a second had not left, and a spare part's parcel started the return period again.
- Asked with three choices: the column, no column with the first parcel held back, as it is. Owner: "Evet, tek sütun".
- `ship_tos.delivered_told_at` INT UNSIGNED NOT NULL DEFAULT 0, the time of the announcement. The data step fills each older address that has a delivered parcel with its last parcel's arrival, only where the column is 0, so no old order is announced again. The rules: `decisions-made-product-353.md`.

## In which order do these steps take the migration file? (architect, 2026-12-25)
- Each is built as a draft off the file's tip and marked in the agent channel when whole: the collation step in a free place, the other three as turns of their own after the turn of TE1; the events table with TT1.
