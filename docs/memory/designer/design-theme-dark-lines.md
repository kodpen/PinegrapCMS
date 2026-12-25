---
name: design-theme-dark-lines
description: Dark mode lines and text of a palette colour: lifted to 3:1 for outlines, focus and range (#9057); the readable text shade; danger red as #ea868f (#9097)
module: design_themes
---

## What went wrong in dark mode?
- Most palette colours are dark brand colours: under 3:1 against the dark body (#212529) and against `bg-body-tertiary` (#2b3035). The dark block of a palette wrote no `--bs-<role>`, so `.btn-outline-*` drew its border in the light colour: Fuchsia's secondary #312e81 measured 1.17:1 on the store template's account bar, and the language and cart buttons read as loose text (#9057).
- The readable text shade (`--pg-<role>-fg`, also `--bs-link-color` for primary) was made for 4.5:1 on the dark body only: 4.09:1 on the account bar.

## What does the generator write now?
- `_pg_theme_role()` (`includes/fn/design_themes.php`) measures the lines of the dark side against #2b3035, the lighter dark surface; what reads there reads on the body too.
- `--pg-<role>-fg` in the dark block: lifted until 4.5:1 on #2b3035 or on the colour's own subtle background, whichever is lighter (`design-theme-dark-subtle.md`); 4.83:1 or more on #2b3035 in the built-in palettes.
- A colour under 3:1 on #2b3035 writes `--pg-<role>-line` and `-line-rgb` in the dark block, lifted toward white to 3:1 (`_pg_theme_readable($c, …, 3, true)`), and the colour itself (or the pale colour's readable shade) as the light block's line, so a light section inside a dark page does not inherit the dark line.
- A colour seen on both writes no line: today only Amber's primary. Silver's primary and Electric Blue's secondary keep the pale pair (`design-theme-pale-colours.md`).
- `bridge.css` reads `var(--pg-<role>-line, var(--bs-<role>))` for the outline border, the disabled border, the focus halo and the range thumb; the parts filled with the brand colour read it on a dark page only (`design-theme-dark-filled-parts.md`).

## What was left as it is?
- `bg-body-secondary` (#343a40) is not measured: text there is not held to 4.5:1.
- The subtle backgrounds, darker than the dark page until then, are lighter than it (`design-theme-dark-subtle.md`).
- A card's edge on a dark page is drawn by the looks (`looks/*.css`), not by the palette.
- A palette made in the editor gets the new pair the next time it is saved (`theme_palette_css`); the 34 shipped files are rebuilt with `php tools/build_theme_palettes.php`.

## What does dark mode do with danger red (#9097)?
- Palettes write no danger role, so Bootstrap kept #dc3545 for `.text-danger` and `.btn-outline-danger` in dark: 3.41:1 on the body.
- `bridge.css` sets `--pg-danger-fg-rgb` to Bootstrap's dark danger text shade #ea868f under `[data-bs-theme=dark]` (6.1:1 on the body, 5.3:1 on #2b3035) and back to the red under `[data-bs-theme=light]`; `.text-danger` and the outline button's text, border and disabled state read it. `--bs-danger-rgb` is untouched, so `.bg-danger`, `.btn-danger` and the outline hover fill keep the red under white text.
- `bridge.css` loads only with a look, a palette or variables; `dark_text.css` does it for the rest (`design-dark-text-without-palette.md`).

## What guards it?
- `tests/design_themes_catalog_test.php`: dark text at 4.5:1 on the body and on #2b3035, every line at 3:1 on both, the lifted line's RGB list, the light block keeping the colour itself, the button borders of `bridge.css` reading the line.

Related: docs/memory/designer/design-theme-dark-subtle.md, docs/memory/designer/design-theme-dark-filled-parts.md, docs/memory/designer/design-theme-pale-colours.md, docs/memory/designer/designer-block-theme-surfaces.md
