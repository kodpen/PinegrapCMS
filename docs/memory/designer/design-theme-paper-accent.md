---
name: design-theme-paper-accent
description: A palette's optional paper and accent (TF3 of plan template-refresh): what the stylesheet writes, the bridge's body and accent rules, the new palettes listed first, the looks Pill, Layered and Paper
module: design_themes
---

## What does a palette of four colours write?
- `pg_design_palette_css($primary, $secondary, $title, $paper = '', $accent = '')`; a palette row of `pg_design_palettes()` may carry `paper` and `accent`. Without them the stylesheet is the two-colour one byte for byte: the 22 palettes of today and every custom palette are unchanged (`php tools/build_theme_palettes.php --check`). A paper or accent that is not `#rgb`/`#rrggbb` returns false.
- Paper, light block: `--pg-paper`, and `--bs-tertiary-bg` / `--bs-secondary-bg` (+ `-rgb`) as the paper 3 % and 8 % darker, so a band still shows on the page. `--bs-body-bg` is never set: cards, fields and menus stay white.
- Paper, dark block: `--pg-paper: var(--bs-body-bg)` and Bootstrap's dark surfaces (`#2b3035`, `#343a40`) written back, as `:root` matches a page that is dark as a whole too. A dark design does not use the paper.
- Accent: `--pg-accent` (+ `-rgb`), `--pg-on-accent` (`#1c1d22` or white, whichever reads better, as the drawing's `on()`), and `--bs-highlight-bg` / `--bs-highlight-color` for `<mark>`, in both blocks. Never a button's or a link's colour.
- The comment line names them: `Generated from #a, #b, paper #c and accent #d.`
- No `var(--bs-*-rgb)` in the generator: `check_bs6.php --strict` reads `design_themes.php` as panel code and refuses it.

## Where does the paper show?
- `assets/css/themes/bridge.css` ("Paper and accent"): `body { background-color: var(--pg-paper, var(--bs-body-bg)); }` (Bootstrap's own rule without a paper), `.text-bg-accent` and `.bg-accent` (Bootstrap's warning yellow without an accent). A template uses those two classes for small parts; none does yet.
- Seen on a sandbox (Cafe, Terracotta): page `#fbf6f0`, cards white; with `data-bs-theme=dark` on `<html>` the body and cards are `#212529`.

## Which palettes come first?
- The new ones lead `pg_design_palettes()`, so the Theme pane (after "Bootstrap"), Choose a Template, the installer and the preview addresses list them first; the 22 follow in their old order. Values: `design-theme-new-palettes-drawing.md`.
- The editor's list draws the paper and the accent as two more strips of the round swatch (`palChip()` in `style_designer.src.js`); the theme picker's palette cards draw them in their strip (`theme-picker-script.md`).
- `pg_design_palette_colors()` still returns primary and secondary only: the API's `colors` object and its schema are unchanged.

## What is not in yet?
- Pine, the twelfth palette, came with TF5 (#13274), after Rosewood as drawn. Not in yet: the two optional colour fields of "Your colours" (the custom palette editor, endpoint `theme_palette_save` in `includes/panel/designer.php`): a second PR, as that file and the `p.json` shard were held by TF1 (#13201). The catalog's custom palettes do not carry the two yet.

## What are the three looks?
- `looks/pill.css`, `layered.css`, `paper.css`, written on Organic's full token set; values as drawn (`design-theme-new-palettes-drawing.md`). Paper's 1.5 px lines draw as `border` 2 in its `preview` row (the drawing rounds to whole units).
- The Turkish of "Pill" is the existing key's "Hap (tam yuvarlak)", shared with a shape option; the sheet's "Oval" was not taken so as not to change that option's label.
- `tests/design_theme_paper_accent_test.php` holds the byte-for-byte rule, the drawn values and contrasts, the order and each look's tokens.

Related: docs/memory/designer/design-theme-new-palettes-drawing.md, docs/memory/designer/design-theme-look-and-palette.md, docs/memory/designer/design-template-theme-suggestions.md
