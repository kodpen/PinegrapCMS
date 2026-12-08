---
name: bug-hunt-areas-designer-theme-vars
description: Bug hunt of the designer theme variable blocks (2026-12-08): the PHP twin of the Themes panel helpers and the 11.0.32 split; four faults fixed in both twins, what read clean, what is left
module: designer_theme_vars
---

## Which area was it?
- The Themes panel's rule-block helpers in `assets/js/style_designer.src.js` (`_findRuleBlock()` to `_sdThemeCssFromUserStyles()`) and their PHP twin `includes/fn/designer_theme_vars.php`, which upgrade step 11.0.32 uses (`designer/designer-theme-light-selector-upgrade.md`). The step itself was read only.

## What was fixed?
- A hand-written light block whose last declaration had no `;` (`{--bs-body-bg:#new}`) took a moved colour into its value: the split wrote `--bs-body-bg:#new\n  --bs-link-color: #00f;`, so the page lost its background and its link colour. `_themeSetDecl()` adds the `;` first.
- A comment between declarations hid the variable after it from `_parseThemeDecls()`: the panel showed it unset, and the split overwrote the design's newer light colour with the old block's. Comments are dropped before the split on `;`.
- A commented-out old block was split and its colours added to the live light block (a commented `--bs-link-color: red` turned the links red); a commented-out dark selector before the old block took the shared block into the comment (font and radius lost). Blocks inside `/* */` are not the panel's.
- An old block inside `@media print` after the dark block was moved out of it (a 10pt print font on screen); one inside a media query beside a light block was dropped. A nested block is split where it is, and the panel writes no value into a nested block.

## What was read and found clean?
- Byte parity: 27,000 random texts (selectors, braces, comments, CRLF, U+00A0, U+FEFF, multi-byte text) through the split, the theme stylesheet, a light and a dark write and the read gave the same bytes in both twins, before and after the fixes.
- The JSON layer (objects kept as objects, flags as the editor and the template saver write), the old theme file shape check, the guard of 100 passes.

## What is left?
- A `}` or `/*` inside quotes still counts as a brace or a comment in both twins: rare in variable blocks, and a fix needs a CSS tokenizer.
- `_themeSetDecl()` also rewrites a matching declaration inside a comment of the block: harmless, the comment's text only.
