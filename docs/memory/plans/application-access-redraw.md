---
name: application-access-redraw
description: Plan (owner 2026-12-24): Application Access drawn again: area tiles in the list, a rail an area, windows instead of drawers, the token first, one agent start text; steps AR1-AR6
priority: 7
---

## What is it for?
- Owner (2026-12-24, in the architect's window): "izinler uzadıkça karmaşıklık arrttı ve izinlerin uzaması hiç fayda sağlamıyor. gerekirse izinler için ikon ayarlar rengine göre anlarız birde izinleri verme alanı da ayrıca karışık geliyor uygulama eklerken."
- And: "uygulama ekleme ve görüntüleme modal gibi olabilir side panel dar kalabiliyor son özellikler ike".
- What he met: a list row that prints every permission group as a pill, a picker of about sixty rows of three buttons, two drawers 760 px wide holding seven tabs.
- His yes to the drawing, "Bu düzen olsun": `workflow/decisions-made-panel-28.md`. The drawing: `plans/application-access-redraw/drawing.html`, four frames.

## What holds for every step?
- No schema, no new permission, no change to what a key may do: the posted names and the save stay, as do the starting points, the guides' texts and the Agents card's functions (`api/application-access-overview.md`).
- Colour never speaks alone: every tile and rail has its words for a screen reader and in its title.
- Parts are copied from the Design examples screen: Step line, the reach scale (`pg_reach_scale()`), Copy button, Choice cards, the segmented control. A part built for the first time joins that screen in the same PR.
- Every step opens the screen on a sandbox, light and dark, at 1280 and 390 px, and fixes what it meets on it.
- The screens in words: `application-access-redraw-screens.md` (list, picker, window) and `application-access-redraw-connect.md` (New application, Connect, the agent's set-up).

## Which steps? (claim as `[plan:application-access-redraw] AR1 — …`)
The plan's holder marks lines `free`; a line without the word waits. They follow each other: one screen, one file.

- AR1 (M) `free` The list's "Access" column: one pure function that reads an application's level an area, the seven tiles, the summary words, the popover, the legend; a card on a phone. Tests first.
- AR2 (M) after AR1: the picker as rails: an area's rail, its rows on opening, the mixed state, search and the three bulk chips, the "What this application can do" column.
- AR3 (M) after AR2: the application opens in a window with its tabs; `openApp()` and the links that open an application keep working; a full sheet on a phone.
- AR4 (M) after AR3: New application in a window under the Step line; Connect shows the token first.
- AR5 (M) after AR4: Connect for an agent: where it runs, the set-up sketch, one start text with both ways to wait.
- AR6 (S) after all, by the architect: the `api/application-access-*` files written anew, the drawing and this plan's files deleted.

## What is left out?
- Permissions by single route, a key that expires by date, more than one OAuth application: as before.
- The leave-page question after a new key was closed is bug #19709, a PR of its own; AR4 keeps its fix.
- Connections and the Agents card are not drawn again.
