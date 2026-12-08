---
name: decisions-made-product-192
description: Decisions made, product part 192 (2026-12-08): ws_scheduled_actions gets one column marking when the conversion to a flow last refused a row, so refused rows stop starving later ones
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-191.md`.

## Does a refused scheduled action get a mark in the table? (owner, 2026-12-08, agent channel message 1196)
- The case (issue #14457): a scheduled action the conversion to a flow refuses was drawn again on every pass of the driver (up to 5 seconds a screen load), and past 200 refused rows a later action was never converted.
- Asked: one column in `ws_scheduled_actions`, or no column and only Edit on the action's card converts.
- Owner (2026-12-08): "Evet, sütun ekle".
- Decided: one column, added in the migration step of the open version 2026.11.0 with `install_add_column()`, holds when the conversion last refused the row.
- Rows never refused come first. A refused row is tried again only when it changed after the mark or the mark is older than a day. The 200-row limit and the 5-second budget stay.
- For running sites: nothing seen changes. A refused action keeps running as it is, and Edit on its card converts as before.
- The column's name and type are the worker's, following the table's other time columns; the PR's body names the `[SCHEME]` item.

Related: docs/memory/workspace/workspace-flows-not-converted.md, docs/memory/release/release-status.md
