---
name: pick-pack-slip
description: The packing slip for a "Packing only" user: which address's slip prints, what the paper leaves out for that right, where Print Packing Slip stands on Pack and on a wave's Addresses
module: pick_waves
---

## Whose packing slip does a "Packing only" user print?
- Architect (2026-12-24): a packer prints the slip of an address they may pack, nothing else of the order. The slip goes into the box, so who fills the box prints it.
- `pg_pick_slip_ids($user, $ship_to_ids)` (`includes/fn/pick_waves.php`) is the one rule; `print_packing_slip.php` and both buttons ask it. It reads the addresses with `pg_pick_waiting_addresses()`, as the Pack screen does before it opens one, and keeps those with units still to send.
- An address already packed: only for the user who checked that pack, as its label (`pick-pack-pack.md`), also once it is sent, as long as the Pack screen opens it. Packed by somebody else, or sent without a pack: no.
- Any other address answers as one that does not exist ("The recipient could not be found.", 404).
- Role below 3 or the orders right: every slip.

## What does the paper leave out for that right?
- What the Pack screen leaves out, through the same functions: the order's note by `pg_pack_order_note()`, the shipping form's and the product form's answers by `pg_pack_rows_shown()` (`pick-pack-notes.md`): no e-mail address, a file is its name without a link.
- The slip holds no price, total or link into the order for anybody. The delivery address and phone stay: they are the parcel's.

## Where is the button?
- "Print Packing Slip", quiet, above an open address on Pack, in every state of the pack and after its last scan, and on a wave's Addresses rows; only where the rule says yes. It opens the slip in a window of its own, as the order screen's button.

Tests: `tests/pack_slip_test.php`. Related: docs/memory/commerce/pick-pack-pack.md, docs/memory/commerce/pick-pack-notes.md, docs/memory/commerce/pick-pack-tables.md
