---
name: pick-pack-slip
description: The packing slip for a "Packing only" user: which address's slip prints, what the paper leaves out for that right, where Print Packing Slip stands on Pack and on a wave's Addresses
module: pack
---

## Whose packing slip does a "Packing only" user print?
- Architect (2026-12-24): a packer prints the slip of an address they may pack, nothing else of the order. The slip goes into the box, so who fills the box prints it.
- `pg_pack_slip_ids($user, $ship_to_ids)` (`includes/fn/pack.php`; its pure part `pg_pack_slip_prints()`) is the one rule; `print_packing_slip.php` and both buttons ask it. It reads the addresses with `pg_pick_waiting_addresses()`, as the Pack screen does before it opens one, and keeps those with units still to send.
- An address already packed: only for the user who checked that pack, as its label (`pick-pack-pack.md`), also once it is sent, as long as the Pack screen opens it. Packed by somebody else, or sent without a pack: no.
- Any other address answers as one that does not exist ("The recipient could not be found.", 404).
- Role below 3 or the orders right: every slip.

## What does the paper leave out for that right?
- What the Pack screen leaves out, through the same functions: the order's note by `pg_pack_order_note()`, the shipping form's and the product form's answers by `pg_pack_rows_shown()` (`pick-pack-notes.md`): no e-mail address, a file is its name without a link.
- The slip holds no price, total or link into the order for anybody. The delivery address and phone stay: they are the parcel's.

## What does the slip of a box closed short say?
- "Missing from this parcel: Strawberries × 1" in a box above the lines (`pg_pack_slip_missing()`, #20422); the lines keep the units still to send. Before, the customer read two and found one. Gone once the pack is finished or the missing units are refunded. Two sizes of one name carry their code, "Work shirt (SHIRT-M) × 1" (`pg_pack_names_apart()`), on the order screen's "Missing" and the pick list's "not picked" too, also when only one size is missing.

## What does it say of goods not in the shop yet?
- The quantity is what goes into this parcel (36 of 60), a line with nothing in it stands with 0, and "Not in this parcel: …" names the rest (`pick-pack-line-state.md`). The slip of a further parcel lists that parcel alone (`pg_pack_slip_parcel()`, `pick-pack-parcels.md`).
- A set's missing part on its own: the set's line names that part alone with "–" as its quantity (`pg_pack_slip_contents()`, `pg_pack_slip_quantity()`, #23256). Before, the box with one milk bar said "0 × Milk praline, 1 × Milk bar, 0 × Nougat bar", quantity 0.
- The whole quantity stays where nothing of the address is here yet, on a marketplace's order and on cash on delivery.

## Where is the button?
- "Print Packing Slip" (`pg_pack_slip_button()`), quiet, above an open address on Pack, outside `#pack`, which the last scan empties; a printer icon on a wave's Addresses rows still in the wave. Only where the rule says yes, for who sees orders too. It opens the slip in a window of its own, as the order screen's button.

Tests: `tests/pack_slip_test.php`. Related: docs/memory/commerce/pick-pack-pack.md, docs/memory/commerce/pick-pack-notes.md, docs/memory/commerce/pick-pack-tables.md
