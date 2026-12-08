---
name: designer-theme-blocks-not-the-panels
description: Which variable blocks the Themes panel and the 11.0.32 split leave alone (in a comment, inside @media), how comments between declarations and a missing last `;` are read and written
module: designer_theme_vars
---

## Which blocks are not the panel's?
- A block inside `/* */` or inside another block (`@media`, `@supports`, a nesting rule) is never found as the light, shared or dark block: `_themeFindBlock()` skips it with `_themeCommentEnd()` and `_themeDepthAt()` (PHP `pg_theme_vars_comment_end()`, `pg_theme_vars_depth_at()`). A panel value goes to the page's own block, created when only a nested or commented one exists.

## What does the split do with them?
- A commented-out old block (`/* :root, [data-bs-theme="light"] {…} */`) stays as written and adds no colour to the live light block.
- An old block inside `@media` is split where it is: its colours go to a light block beside it in the same `@media`, never moved before the dark block nor merged into the page's light block, so a print or wide-screen value keeps its condition.

## How are comments between declarations read?
- `_parseThemeDecls()` drops comments before it splits on `;`, so `/* page */ --bs-body-bg: #fff` and a `;` inside a comment hide no variable; a value's inline comment is not part of what the panel shows. The split keeps a newer light value behind a comment.

## What about a last declaration without `;`?
- `_themeSetDecl()` puts a `;` after it (after a trailing comment too) before it appends a variable; without it the new variable became part of the old one's value and both were lost.

## Why?
- Bug hunt of 2026-12-08 (`workflow/bug-hunt-areas-designer-theme-vars.md`); tests in `tests/designer_theme_vars_test.php` (`test_designer_theme_vars_hunt_faults()` and the twin parity of writes and reads).

Related: docs/memory/designer/designer-theme-light-selector-upgrade.md, docs/memory/designer/designer-theme-panel-light-selector.md
