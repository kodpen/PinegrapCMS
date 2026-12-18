---
name: decisions-made-panel-24
description: Decisions list, panel part 24 (2026-12-18): a drawer's backdrop only dims the page, it no longer blurs it; the dim is the look's scrim by the architect's settlement (poll 307)
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-panel-23.md`.

## Does a drawer blur the page behind it? (owner, 2026-12-18, agent channel poll 307, channel message 3576)
- Owner (2026-12-18, agent channel message 3565, with a picture of the Workspace's task drawer): "bootstrap drawer ciddi kasma yapıyor açılma sırasında kapanma sırasında ve açıkken içinde bir yere tıkladığımda dahil olmak üzere kasma gecikme oluyor."
- What was found: Bootstrap 6 gives every drawer's backdrop a blur of 8 px over the whole window and animates it for 0.3 s on opening and closing. The panel turned that off for a dialog when it moved to Bootstrap 6 and not for a drawer.
- Measured on a development site (the task drawer): the script side is small (a click 2 ms, the drawer's 780 nodes built in one 62 ms task, a click inside 15 ms, closing 24 ms, the page behind still). The paint time could not be measured, so the blur is the strongest candidate, not a proven cause.
- Asked with three choices: no blur, the dim alone (the architect's recommendation); 2 px and not animated; as it is.
- Owner (2026-12-18): "Kalksın, yalnızca karartma kalsın".
- So: no drawer of the panel or the Workspace blurs the page behind it, a sheet from the bottom included; the backdrop only dims.

## Which dim, and how is the blur taken off? (architect's settlement, 2026-12-18, the owner's to change)
- The dim is the look's scrim, `--pg-scrim` (30 % light, 60 % dark). Bootstrap's drawer backdrop is 25 % of the body colour, which without the blur does not set the drawer off the page.
- An open drawer's `::backdrop` computes `backdrop-filter: none`, not a blur of 0 px, so the browser builds no filter layer; the transition no longer names `backdrop-filter`.
- Stays: the settings dialog's 2 px blur and the acrylic look; a drawer's surface, shadow, gap and corner (`decisions-made-panel-21.md`).
- If the lag stays after it: the next candidate is the acrylic look's 100 px blur on the side menu.
- Not built on 2026-12-18; given out as one fix (agent channel message 3582). Its PR corrects `ui/panel-drawer-default.md` and `ui/look-sheet-dialogs.md` and removes this line.

Related: docs/memory/workflow/decisions-made-panel-23.md, docs/memory/workflow/decisions-made-panel-21.md, docs/memory/ui/panel-drawer-default.md, docs/memory/ui/look-sheet-dialogs.md
