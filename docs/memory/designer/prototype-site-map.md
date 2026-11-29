---
name: prototype-site-map
description: The Prototype view's site map arrangement (PF2): View › Arrange by, rows by clicks from the start page, folded branches, frames that keep their place, the Links tab's "N clicks from Start"
---

## What does View › "Arrange by" offer?
- Two rows atop the View menu, one of two (`menuitemradio`, a tick): "Flow" (`prototype-arrangement.md`) and "Site map", kept in this browser (`pg_proto_arrange` = 'tree').
- In the site map View › "Shared parts" and "E-mail pages" are disabled with the tip "The site map shows the pages only.", More › "Tidy up" with "Pages are arranged by the site map." (`_sdProtoArrangeMark()`, `_sdProtoTidyMark()`).

## How is the site map laid?
- `layout()` with `opts.arrange 'tree'` runs `treeLayout()`: the core's `tree(ids, edges, start)` (parent, children, depth, under) and `arrangeTree(t, opts)` (`ui/graph-canvas-core-logic.md` names the core's pure helpers).
- Rows by clicks from the start page under "Start", "1 click", "{n} clicks", last "No link leads here" (a wrapped grid of eight). A page hangs under the page that first leads to it: of two at the same depth, the first in the strip's order. A loop changes nothing; no start puts every page in the last row.
- A link of a shared part, and a page a shared system widget's settings lead to (`reaches`), count for each page placing it, as `problemsOf()` reads reach.
- Not drawn, marked `folded` for `withoutFolded()` (which now leaves out folded chips too): the shared parts, every chip, the e-mail pages (but a start that is one). Their links still count: the "N pages · N links" count and `problemsOf()` read the whole layout.
- Row gap 144 (`GRID.gap + GRID.head + 8`): with 96 the next row's heading lay over the far-away names (12 px at any zoom).
- Plain lines (`g.sd-proto-tree`, `.sd-proto-tree-line`) from a parent's foot to each child's top, under the arrows; the selected page still draws its own arrows.

## How does a branch fold?
- A page with pages under it carries at its foot `.sd-proto-fold`: their number ("6 pages", the whole branch) and a caret. Folded, the branch is one stacked box `.sd-proto-stack` (248 × `FRAME.stackH` 64) in the next row; a press on either unfolds it.
- "Unfold all" (`.sd-proto-unfold`) stands in the map's top left corner while a branch is folded, under the zoom's "All" when both show.
- Folds: frame ids in `pg_proto_fold_<style id>` (this browser); an inner fold comes back when the outer one opens.
- A search hit, a picked link or a problem row on a page in a folded branch opens every fold above it first (`_sdProtoUnfoldTo()` in `_sdProtoShowFrame()`); on a shared part or an e-mail page the view goes back to Flow.

## Do frames move in the site map?
- No: the core's new adapter field `fixed(item)` makes a drag on a frame pan the canvas and `moved()` is never called; a sketch page still moves. Saved places are neither applied nor written (K6 stays: the stored `proto` places are kept for Flow).

## What does the Links tab say?
- In both arrangements, under the selected page's name: "2 clicks from Start" with the quiet link "Show the path", "No link leads here from Start." without one, nothing on the start. "Show the path" draws the shortest path from the start to it (`prototype-shortest-path.md`).
- Paths are worked out on the whole layout (`_sdProtoPathMap()`): a step through a part switched off or a folded page still counts and is named in the bar.

## How is it checked?
- `test_graph_canvas_tree_and_its_levels`, the `fixed` drag in `test_graph_canvas_boxes_and_arrows`; `test_proto_hotspots_layout_as_a_site_map`, `_view_site_map`; `designer_canvas_bar_test.php` (the View menu).
- Opened on the sandbox's Clinic template (41 pages) at 1,440 and 390 px (PR #12539). Fit on a map too large starts at its "Start" heading (`fitStart()`): at 390 px the centred start cut the tree's left off.

Related: docs/memory/designer/prototype-arrangement.md, docs/memory/designer/prototype-shortest-path.md, docs/memory/designer/prototype-far-and-states.md, docs/memory/plans/prototype-features.md
