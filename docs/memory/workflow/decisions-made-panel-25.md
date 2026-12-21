---
name: decisions-made-panel-25
description: Decisions list, panel part 25 (2026-12-21): the bell's drawer and the Settings window build no blur over the page behind them; the page is only dimmed by the look's scrim
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-panel-24.md`.

## Do the bell's drawer and the Settings window blur the page behind them? (owner, 2026-12-21, agent channel message 4753)
- Before: a drawer's backdrop only dims the page (`decisions-made-panel-24.md`); that entry left the Settings window its 2 px blur over the scrim and the acrylic look its frosted surfaces, "not changed without the owner's word" (`ui/panel-drawer-backdrop.md`).
- Owner: "bildirim panali ve ayarlar sayfası da arkaplan da blur lu o da kasma yapıyor daha önce görev ekleme drawer ı için düzeltmiştik."
- So: opening the bell's drawer or the Settings window builds no blur layer over the page. The page behind stays sharp and is dimmed by `--pg-scrim`, in both themes, with the acrylic look on or off.

## What is the architect's, not his?
- Architect (2026-12-21): the Settings window's scrim loses its 2 px blur; its side column (`.pg-sm-side`) and the dialogs a category opens over it (`#pg_settings_modal_extras`) take the card's surface in place of the frosted one. Menus and popovers of the acrylic look stay as they are.
- The bell's drawer is a `.drawer`, so the rule of part 24 should already hold for it. What blurs there was not found by reading the source: the step measures it on a sandbox first.
- Nothing was measured: the blur is the suspect the owner names, as in part 24, not a proven cause.

## Is it built?
- Not yet (2026-12-21): issue #17207.

Related: docs/memory/workflow/decisions-made-panel-24.md, docs/memory/ui/panel-drawer-backdrop.md, docs/memory/ui/look-settings-screens.md
