---
name: decisions-made-product-144
description: Decisions made, product part 144 (2026-12-02): a list's phone card shows the record's name, its first four shown columns and its buttons; "Details" opens the rest in the details panel
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. An earlier part: `decisions-made-product-143.md`.

## What does a list's card show on a phone? (owner, 2026-12-02, agent channel poll 26, message 361)
- Before: below 768 px a card printed every shown column under the name, a label and its whole value (owner #2255). A product was 17 lines and 660 px, one record a screen; leaving out the empty values (PW1, #12914) brought it to about 13 lines.
- How it came up: the owner asked for the toured screens to be checked on a phone (2026-12-02, agent channel); the architect's pass at 375 px.
- The question, with the ways offered: the first four columns and "Details"; as it is, every column on the card.
- Owner: "İlk dört sütun ve Ayrıntılar".
- Decided: a card shows the record's name, its first four shown columns and its buttons; "Details" opens the other columns in the details panel. The order in the Columns menu says which columns stand in front. Three or four records fit a screen.
- Architect (2026-12-02): an empty value among the four is left out and no fifth column takes its place, so every card of a list shows the same columns; while quick edit is on, the card shows every column, as a field behind "Details" could not be typed in.
- This replaces "every column on the card" of #2255. The card's drawing stays: a block of the frame's surface, a label and the whole value.
- Not changed: a list from 768 px, the details panel and its rule, the Columns menu.
- Running sites: no stored value changes; a user's kept column order now also says what a phone card shows.
- Plan: `plans/phone-width-fixes.md`, step PW4 (`plans/phone-width-fixes-pw4.md`).

Related: docs/memory/workflow/decisions-made-product-143.md, docs/memory/plans/phone-width-fixes-pw4.md, docs/memory/ui/list-table-phone.md, docs/memory/ui/details-panel-rule.md
