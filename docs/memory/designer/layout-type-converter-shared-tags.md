---
name: layout-type-converter-shared-tags
description: An if/else of a layout file whose branches open a wrapper and share the closing tag after it (the shop pages' first column): how the converter draws both cases, and what it reports instead
module: layout_convert
---

## What went wrong?
- The full-width shop layouts (999, 1000, 1001 of both starting sites) open their first column with `if (!$currency): <div class="col-sm-12"> else: <div class="col-sm-6"> endif`, closed once later. Both opening tags were kept, so the parser put "no currency choice" around "has currency choice" around the rest of the page: the saved page drew no search form and no product, while the canvas showed its samples (#21130).

## How is such a pair converted now?
- A flagged branch's text waits for the block's `endif` (`$settle` in `pg_layout_convert()`), then `_pg_lc_branches_kind()` tells what the branches are to each other.
- `whole` (each closes what it opens): each branch under its flag.
- `open` (each leaves the same elements open): what stands up to the shared closing tags is written once in each branch's wrapper, under that branch's flag (`_pg_lc_shared_expand()`), so each case keeps its own width. The converted shop page holds the search form twice; one is drawn.
- `loose` (they leave different elements open, or only one does): the first branch is drawn always and the condition is in the dropped list. The same when the shared part holds a list or a section of the widget, which is never written twice, or when its closing tags are not found.
- A flagged branch that leaves a wrapper open beside one drawn always (`else` = `keep`) is left out and reported.
- Tags are read as a browser reads them: a closing tag closes what stands open inside it, one with nothing to close is passed over. Several shipped layouts hold such stray tags and convert as they did.

## Which rule does a test hold?
- `test_lc_no_condition_inside_its_opposite` (`tests/layout_convert_test.php`) converts all 142 mapped layout files of the two starting sites: no node under a flag stands inside one under the opposite flag (opposites read from the maps' `else`).
- Of the shipped layouts with a pair of this shape: express order 256 is the widget's own section and shipping method 145 skips its protected row, so neither was affected; 881 belongs to a standard page, which is not converted.

## What still differs on a converted shop page?
- Seen on the sandbox (2026-12-25), not the converter's reading of tags: the widget's breadcrumb stands behind the first row of photos (the theme's masonry places them over it), and the classic page's RSS icon under the list is not drawn.

Related: docs/memory/designer/layout-type-converter.md, docs/memory/designer/layout-type-converter-catalog.md
