---
name: design-theme-dark-subtle
description: Dark mode subtle background of a palette colour (alert, soft band, badge, table row): lighter than the page, 20% of the line colour; emphasis, link and border shades lifted for it
module: design_themes
---

## What went wrong?
- The dark block's `--bs-<role>-bg-subtle` was the colour darkened by 80%: darker than the dark body (#212529) for 67 of the 68 built-in colours (Ink & Sand #06080a, 1.30:1). `.alert-primary`, `.bg-primary-subtle` bands and badges and `.table-primary` rows read as a hole in the page.

## What does the generator write now?
- `_pg_theme_role()` (`includes/fn/design_themes.php`), dark block only. "Line" is the colour lifted to 3:1 on the dark surfaces (`design-theme-dark-lines.md`).
- `--bs-<role>-bg-subtle`: 20% of the line mixed into #212529. 1.20 to 1.62:1 against the body (Coral's primary the closest, 1.195; Silver's primary the furthest); body text on it 7.31:1 or more.
- `--bs-<role>-border-subtle`: 40% of the same line. 1.28 to 1.65:1 against the background, 1.53:1 or more against the body. 35% would fall to 1.20:1 against the background; 45% takes body text on a part filled with the border colour under 4:1 (Silver).
- `--bs-<role>-text-emphasis`: lifted to 4.5:1 on the new background.
- `--pg-<role>-fg`, its RGB and hover twins and the link colour: lifted to 4.5:1 on whichever of #2b3035 and the new background is lighter (always the background today).
- Architect (2026-12-22): the 20% share is not made smaller to keep a text shade; the text is lifted instead. The light block stays byte for byte the same.
- The two lifted text shades are measured as written, in whole numbers (`_pg_theme_readable(…, true)`): rounding alone took Crimson's emphasis to 4.48:1.

## Which designs change?
- The 34 built-in palettes: their files are rebuilt with `php tools/build_theme_palettes.php`. A palette made in the editor changes when it is saved again.
- Success, info, warning and danger are Bootstrap's own and keep their dark subtle backgrounds.

## What was left as it is?
- One role's text on the other role's band is not measured by the rule: `.text-secondary` on `.bg-primary-subtle` is under 4.5:1 in four palettes (Silver 3.91, the others 4.44 to 4.49), `.text-primary` on `.bg-secondary-subtle` in six (Electric Blue 3.88, the others 4.41 to 4.49).
- Light mode: a colour's readable shade (`--pg-<role>-fg`, links) is made for white, not for the colour's own subtle background. There it is under 4.5:1 for 26 of the 68 colours, 13 primaries and 13 secondaries: Coral's primary 3.41, Electric Blue's 3.74, Amber's 3.81, Classic Blue's 3.89, up to Sage's 4.497. Emphasis text reads on all of them (7.35:1 or more).

## What guards it?
- `tests/design_themes_catalog_test.php`: all 68 colours for the background, its border and the three texts on it, and one hash over the light blocks.

Related: docs/memory/designer/design-theme-dark-lines.md, docs/memory/designer/design-theme-dark-filled-parts.md, docs/memory/designer/design-theme-pale-colours.md
