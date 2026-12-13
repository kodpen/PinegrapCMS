---
name: decisions-made-panel-21
description: Decisions list, panel part 21 (2026-12-12): every drawer floats off the screen's edge as Bootstrap 6 builds one; the gap, the corner and what stays out are the architect's settlement
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-panel-20.md`.

## Does a drawer float off the screen's edge? (owner, 2026-12-12, agent channel message 1947)
- His words: "bootstrap 6 daki gibi yapalım drawer ları, kenarlarındaki payları bizim yazılım bügün silip dayıyor, bunun yerine kenardan payları olan orjinal bootstrap 6 drawer mantığına geri getirelim. birçok alanda bu drawerlardan bar hepsini düzeltelim. radiuslar tekrar değerlendirilmeli bootstrapin drawer radiusları bize uymayabilir."
- Yes: every drawer of the panel and the Workspace leaves a gap to the screen's edge, as Bootstrap 6 builds a drawer. The panel had set that gap to nothing and the corner square when it moved to Bootstrap 6, to keep the old look; only the report settings and the Connections drawers floated.
- All of them are put right, not a few (#15282, #15286, #15308, #15339): `ui/panel-drawer-default.md`.
- The look approved on 2026-11-12 (`decisions-made-panel-7.md`, `ui/look-sheet-dialogs.md`) already drew a drawer with a 20 px corner, the card's surface and the large shadow. This decision makes it the default.

## Which gap and which corner? (architect's settlement, 2026-12-12, the owner's to change)
- The corner is weighed anew as he asked: 20 px on all four corners, the dialog's (`--pg-radius-sheet`). Bootstrap's 12 px is not used: it is under the 14 px card that sits inside a drawer.
- The gap is 12 px, 8 px under 576 px; Bootstrap's is 16 px. The two drawers that floated used 12, and 16 on each side takes 32 px from a drawer on a small screen.
- A sheet from the bottom floats too, on a phone 8 px from the left, the right and the bottom plus the safe area, rounded on all four corners.
- Drawn and shown to the owner the same day; the drawing was removed once built, its measures are in `ui/panel-drawer-default.md`.

## What stays as it is?
- The main menu's drawer on a phone: not a Bootstrap drawer, it keeps the edge.
- The Page Design Studio's "Theme" drawer: it lies over the right column with no scrim.
- A drawer's width and height: what each screen sets.

Related: docs/memory/ui/panel-drawer-default.md, docs/memory/ui/look-sheet-dialogs.md, docs/memory/workflow/decisions-made-panel-7.md
