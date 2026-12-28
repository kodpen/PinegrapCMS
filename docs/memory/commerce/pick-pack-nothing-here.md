---
name: pick-pack-nothing-here
description: A pick list line with nothing in the shop asks for no tick and does not hold the wave from "All picked"; when it is judged, goods that arrive meanwhile, the printed list, the API
---

## Which line asks for no tick?
- Architect (2026-12-26): a line with nothing in the shop asks for no tick and does not hold the wave, judged by the one function when the wave is drawn and when it is closed; goods that arrive meanwhile go to the next wave.
- Nothing in the shop: `here` is 0 in `pg_pack_lines_with_states()` (`pick-pack-line-state.md`). A line with some units here (36 of 60) is ticked as any other.
- `pg_pick_lines_asked()` (`includes/fn/pick_pack.php`) gives every line `asks`; `pg_pick_list_ticked()` counts `total` from those lines alone, so "3 of 3 picked" can stand over four rows. A line ticked before its goods went stays ticked and counted.

## When is it judged?
- When the wave is drawn (`pg_pick_wave_now()`: the wave's screen, the printed list, `GET /pick-waves/{id}`): an open wave whose asked lines are all ticked turns All picked there, without a further tick.
- At each tick (`pg_pick_wave_tick()`): the lines are read anew, and the screen sends the keys it drew without a box (`none`), so goods that came in since the screen was drawn do not hold the wave.
- In an All picked wave a line not ticked had nothing here when the wave was finished. Its goods, once in, are marked "For the next wave" and get no box; the address waits again once the wave is closed. An untick opens the wave, and then such a line is asked for.

## What is not All picked?
- A wave with nothing in the shop at all: it stays Open and its bar says "Nothing of this wave is in the shop yet."
- A closed wave shows every line with its box, as before: it no longer knows what was in the shop.

## What does paper show?
- The printed list keeps the line in shelf order with its words ("24 on back order, not in yet"), without a box.

## And the API?
- `total_lines` counts the lines that ask for a tick or are ticked, as the screen's bar; `lines` lists them all.

Tests: `tests/pick_nothing_here_test.php`.

Related: docs/memory/commerce/pick-pack-line-state.md, docs/memory/commerce/pick-pack-waves.md, docs/memory/commerce/pick-pack-rules.md
