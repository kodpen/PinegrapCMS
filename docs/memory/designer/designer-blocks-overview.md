---
name: designer-blocks-overview
description: Start file for the designer-blocks-* files: what a block family is in the Blocks palette, the rule that binds it, where the families list and the adding steps are
---

## What is a block family?
- A set of ready sections in the visual designer's Blocks palette, one `componentType` prefix each (`zoo-today`, `zoo-map`). A dropped block is ordinary nodes the editor can change; its CSS rules (`pg-zoo-*`) reach the site through `pg_designer_block_css()`.
- Since step B0 a family lives in its own file, `assets/js/style_designer_blocks_<family>.js`, one `StyleDesigner.registerBlockFamily()` call; the older families (news, creative, maintenance, local business…) stay in `style_designer.src.js` (`designer-block-family-files.md`).

## Which decision binds it?
- Owner, 2026-11-07 (`workflow/decisions-made-product-37.md`, `design-template-own-look.md`): a design template builds the sector sections the palette lacks as a block family first, reuses an existing block instead of a copy, and puts a general section in a general group. Each family file therefore has a "reused instead" list: read it before adding a block.
- Design template plans are paused (`workflow/coordinator-no-plans.md`): no new family is started for a template now.

## Which families are there?
- Every family by its palette group label, the general sections in core groups and the families kept in the core file: [[designer-blocks-families]]. A family step adds its line there.

## Which file holds what?
- A family file `designer-blocks-<prefix>.md`: its source file and group, each block and what it draws, the blocks placed instead and why a near one is not reused, its `pg-*` rules, motion, translation choices, its test.
- How every block is built: `designer-block-markup.md`, `-style.md`, `-theme-colours.md`, `-theme-surfaces.md`, `-sample-content.md`, `-forms.md`, `-motion.md`; palette groups and tabs: `designer-palette-tabs-and-blocks.md`; component rules: `palette-component-rules.md`.
- The template that places a family: `design-template-<prefix>.md`.

## How is a new family added?
- The steps, from the palette search to the family's memory file and its line in the list: [[designer-blocks-new-family]].
