---
name: design-theme-light-soft-band
description: Light mode: links and .text-primary / .text-secondary inside a soft band or alert of their own colour read 4.5:1; the shade 26 palette colours write, where bridge.css draws it
module: design_themes
---

## What was wrong?
- A colour's readable shade (`--pg-<role>-fg`, links) is made for white. On the colour's own subtle background (`.bg-primary-subtle`, `.alert-primary`, the same for secondary) it read under 4.5:1 for 26 of the 68 built-in colours, 13 primaries and 13 secondaries: Coral's primary 3.41, Electric Blue's 3.74, Amber's 3.81, up to Sage's 4.497.

## What is the rule?
- Architect (2026-12-22): one rule for all 68 colours, no exception by name: inside a soft band or an alert of its own colour, a link and the colour's text class read 4.5:1, hover and focus too. Bands keep their background, because lightening it takes the band itself away (Coral 1.04:1 on white); a colour that passes keeps its exact shade; text on white and the dark block do not change.

## What does the generator write?
- `_pg_theme_role()` (`includes/fn/design_themes.php`), light block only: `--pg-<role>-on-subtle-rgb`, the first darker shade in steps of 5% that reads 4.5:1 on the subtle background, measured in whole numbers. The 26 need 5 to 20% (Coral 4.88, Electric Blue 4.84, Amber 4.52:1). The 42 others write nothing.
- No hover shade: today's (`--pg-<role>-hover-rgb`, `--bs-link-hover-color`, 20% darker) reads 4.88:1 or more on all 26, and 4.62:1 or more for any colour tried. Coral's shade for the band is the same colour as its hover shade, so there only the underline shows a hover.
- The emphasis shade is not used: it reads 7.35:1 or more on all of them and would turn links nearly black.
- A changed brand or accent in the Variables tab writes its own shade or `initial` (`design_variables.php`). A palette made in the editor gets the shade when it is saved again.

## Where does bridge.css draw it?
- `--pg-<role>-soft-rgb` is the shade by colour mode (`initial` in dark), `--pg-<role>-band-rgb` what the text takes: set on the band and the alert, set back to `initial` on a card, a list row, a menu, a table, another alert, any other `bg-` class and a dark section inside the band.
- Read by a plain link, `.link-*`, `.text-*`, `.btn-link` and `.nav` links; without it each falls back to the value it had.

## What was left as it is?
- An outline button's label and a link in a `.table-primary` row keep the shade made for white. Text of one colour on the other colour's band is not measured.
- A link colour a design sets by hand over the palette's (`--bs-link-color`, `-rgb`) gives way to the palette's shade inside the primary's band, for the 13 primaries only. A design that wants its own colour there writes `--pg-primary-on-subtle-rgb` itself (architect, 2026-12-22: accepted, the reach is narrow and the link reads).
- A template's User Styles that draw band text in the emphasis shade still win.

## What guards it?
- `tests/design_themes_catalog_test.php`: all 68 colours on their own band, the count of 42 and 26, the light blocks' hash without the new variable, the bridge's rules; `tests/design_variables_test.php`: the reset.

Related: docs/memory/designer/design-theme-dark-subtle.md, docs/memory/designer/design-theme-overview.md
