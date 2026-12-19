---
name: designer-theme-vars-hunt
description: The bug hunt of the Themes panel's variable blocks (2026-12-19, #16940): six faults fixed in the editor and its PHP twin, what read clean, what was left
module: designer_theme_vars
---

## What did the hunt look at?
- The Themes panel's block helpers in `assets/js/style_designer.src.js` and their PHP twin `includes/fn/designer_theme_vars.php`: finding a block, reading its variables, writing one, the 11.0.32 split, the theme file.

## What was fixed (#16940)?
- A variable named in a comment after a declaration was rewritten inside the comment and its `*/` eaten: the rest of User Styles, dark block included, became a comment.
- A write joined the declaration to the line before it (`#111;--bs-link-color: #123;`) and ate the line break before `}`.
- A comment glued to a declaration (`/* brand */--bs-link-color`) hid it, so each write added the variable again.
- A `{` or `/*` in a quoted string anywhere before the blocks hid them; every write added another block. A `}` in a comment in the block ended it early and the new variable went into the comment.
- A `;` in a string (`url("data:…;base64,…")`, `"A;B"`) cut the value read and left its tail on a write; a `;` in a comment kept a colour from moving to the light block in the split.
- A section's rule (`.hero[data-bs-theme="dark"]`) was taken for the page's block, so dark values only reached that section.
- The rules now: `designer-theme-blocks-not-the-panels.md`.

## What read clean?
- The value check of the panel's text boxes (`designer-theme-panel-value-check.md`), the cascade block markers, the theme file's three blocks, the old theme file test, the asset list and template JSON rewrite, the 100-block guard.

## What was left?
- Dropping an emptied block tidies the whole User Styles text (runs of blank lines, leading whitespace), not only around the cut; the split's tests and the 11.0.32 step rely on it, so it stays.
- The mask is cached for the last text; on a 100 KB stylesheet of 1,500 rules a write takes about 0.8 s against 0.5 s before (`_themeDepthAt()` was already linear per block).
