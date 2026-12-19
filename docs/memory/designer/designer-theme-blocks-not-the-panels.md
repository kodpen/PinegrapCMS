---
name: designer-theme-blocks-not-the-panels
description: Which variable blocks the Themes panel and the 11.0.32 split leave alone (in a comment, inside @media, a section's rule), how comments, strings and a missing last `;` are read and written
module: designer_theme_vars
---

## Which blocks are not the panel's?
- A block inside `/* */` or inside another block (`@media`, `@supports`, a nesting rule) is never found as the light, shared or dark block: `_themeFindBlock()` skips it with `_themeCommentEnd()` and `_themeDepthAt()` (PHP `pg_theme_vars_comment_end()`, `pg_theme_vars_depth_at()`). A panel value goes to the page's own block, created when only a nested or commented one exists.
- A rule whose selector only ends in the panel's (`.hero[data-bs-theme="dark"]`, `.card [data-bs-theme="light"]`, `html:root`, `.a :root, [data-bs-theme="light"]`) is a section's rule, not the page's block: `_themeStartsRule()` (PHP `pg_theme_vars_starts_rule()`) wants only whitespace and comments since the last `{`, `}` or `;`. The split leaves such a rule as written.

## How are comments and quoted strings scanned?
- As text, never CSS: `_themeMask()` (PHP `pg_theme_vars_mask()`) blanks comments to spaces and string insides to `_` at the same length. Brace matching, the depth, the comment test, the `;` split and the declaration match all run on it, so a `{`, `}`, `/*` or `;` in a string (`content: "{"`, `url("data:image/png;base64,…")`) or a `}` in a comment hides no block and cuts no value.
- A variable named in a comment or string (`/* was --bs-link-color: #0f0 */`) is never rewritten; before #16940 the write replaced it up to the line end and ate the `*/`, so the rest of User Styles became a comment.
- A comment glued to a declaration (`/* brand */--bs-link-color: red`) is whitespace: the declaration is rewritten, not added again.

## What does the split do with them?
- A commented-out old block (`/* :root, [data-bs-theme="light"] {…} */`) stays as written and adds no colour to the live light block.
- An old block inside `@media` is split where it is: its colours go to a light block beside it in the same `@media`, never moved before the dark block nor merged into the page's light block, so a print or wide-screen value keeps its condition.

## How are comments between declarations read?
- `_parseThemeDecls()` drops comments before it splits on `;`, so `/* page */ --bs-body-bg: #fff` and a `;` inside a comment hide no variable; a value's inline comment is not part of what the panel shows. The split keeps a newer light value behind a comment.

## What does a write keep around the declaration?
- The line break and comments before it, and the line break before a closing `}` when the declaration had no `;`. A removed declaration leaves the comments before it. A comment after the value and before its `;` is part of the value and is replaced with it.

## What about a last declaration without `;`?
- `_themeSetDecl()` puts a `;` after it (after a trailing comment too) before it appends a variable; without it the new variable became part of the old one's value and both were lost.

## Why?
- Bug hunt of 2026-12-08 (#14321) and of 2026-12-19 (#16940, `designer-theme-vars-hunt.md`); tests in `tests/designer_theme_vars_test.php` (`test_designer_theme_vars_hunt_faults()`, `test_designer_theme_vars_blocks_hunt_faults()` and the twin parity of writes and reads, value for value).

Related: docs/memory/designer/designer-theme-vars-hunt.md, docs/memory/designer/designer-theme-light-selector-upgrade.md, docs/memory/designer/designer-theme-panel-light-selector.md
