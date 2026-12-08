---
name: decisions-made-product-184
description: Decisions made, product part 184 (2026-12-08): in a shipped design template the chosen look gives the fonts and the button corner; a template's own fonts show only under its own first look
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-183.md`.

## When another look is chosen, where do a template's fonts and button corners come from? (owner, 2026-12-08, agent channel poll 72, message 1055)
- Measured on a sandbox (home pages, light theme, each template under two looks and two palettes): in 49 of the 56 shipped templates the fonts do not change with the look, because the template's User Styles set `--pg-font-heading` and `--pg-font-body` after the look's stylesheet; in 43 the buttons keep their corner by a class (`rounded-pill`, `rounded-0`).
- Asked: the look gives both, the template's own font staying only under its own first look (proposed); only the button corner follows the look; or both stay the template's.
- Owner: "Görünümden gelsin".
- Decided: the chosen look's fonts and button corner apply. A template's own fonts show only under its own first look.
- For running sites: an installed design is never changed (`designer/design-template-refresh-rules.md`); a site sees this only when it opens the template again.
- The architect's readings, not his words: with no look chosen (plain Bootstrap) a template's fonts stay; badges and chips follow the buttons; a template whose character is a pill or a square corner lists a look with that corner first instead of fixing the class.
- Not measured: pages other than the home, and the dark theme.
- The work: `plans/template-second-round.md`.

Related: docs/memory/plans/template-second-round.md, docs/memory/designer/design-theme-look-and-palette.md, docs/memory/designer/design-template-refresh-rules.md
