---
name: design-template-look-wins
description: data-pg-look on <html> (site, canvas, preview); a design template's fonts only under [data-pg-look], no rounded-pill or rounded-0 on a btn; test and pending list
module: design_themes
---

## What tells a stylesheet which look a design wears?
- `data-pg-look` on `<html>`: the look's key (`organic`, `file-12`), `""` when the design wears none (no look, a framework other than Bootstrap, a saved look whose file has gone). No column; the look's own stylesheet is unchanged.
- Site: `get_page_content.php` sets it on a visual-editor design's page with `pg_design_look_attr_apply()` and `pg_design_worn_look()` (`includes/fn/design_themes.php`), next to the colour mode; not in an e-mail. Nothing is written into the saved page body.
- Canvas: `_sdThemeApply()` sets it on the iframe's `<html>` on every change of the look; preview: `_sdPreviewDocHtml()` through `_sdSetLookAttr()`; both read `_sdThemeWornLook()`, the twin of `pg_design_worn_look()`. Choose a Template's preview (`pg_design_template_preview_html()` in `includes/fn/designer.php`) writes it with the site's two functions; until #17575 it did not, and a template's scoped fonts never showed there (#17450).

## How does a template keep its own fonts under its own look only?
- Owner (2026-12-08, `workflow/decisions-made-product-184.md`): the chosen look gives the fonts and the button corner; a template's own fonts show only under its own first look, and with no look chosen.
- So its User Styles declare `--pg-font-heading` / `--pg-font-body` only in rules under `[data-pg-look="<its first look>"]` and `[data-pg-look=""]`. A look declares its tokens on `:root, [data-bs-theme]`, so the template's rule also names `[data-pg-look="…"] [data-bs-theme]`, or a section that switches to dark takes the look's font back.
- Rules that use a token (`font-family: var(--pg-font-heading)`) stay unscoped.

## What about the button corner?
- No `rounded-pill` or `rounded-0` on a node with class `btn`: the look's `--pg-radius-*` gives the corner. A template whose character is that corner lists a look that has it first (`design-template-theme-suggestions.md`). Badges and chips follow the buttons (architect's reading of the decision).

## What does the test check?
- `tests/design_template_look_wins_test.php`: in every shipped template's pages, shared components and widget trees (e-mail pages and `email_*` components left out) no `btn` node with `rounded-pill` / `rounded-0`, and in its User Styles no `--pg-font-*` declared outside a rule under `[data-pg-look`.
- `_tlw_pending()` lists the templates not moved yet; a template on it that already passes fails the test, so a theme step takes its templates off. Nothing is added to it.
- Started with 51 (47 after TS2 took salon, events, courses and law off): the 49 of steps TS2 to TS15 (`plans/template-second-round-steps.md`) and clinic (4 pill buttons) and playground (28), which the plan had read as already following the look: their fonts do, their buttons do not.
- hello, store, boutique, bookshop and cafe passed from the start.
