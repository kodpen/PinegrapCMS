---
name: prototype-features-steps
description: Plan prototype-features, PF1 and PF2: the viewer's Desktop, Tablet, Phone switch and its buttons' classes; the site map arrangement by clicks from the start page, a folded branch, the tests
---

## Where is the plan?
- `prototype-features.md`. Code read 2026-11-29. `GC` is `assets/js/pg_graph_canvas.js`, `PH` `assets/js/pg_proto_hotspots.js`.

## PF1: how is the screen put together? (board F1)
- The viewer's bar gains, before Close, a three-part switch of icon buttons with the tips "Desktop", "Tablet", "Phone" (their words from 1,100 px on).
- Tablet draws the page's frame 768 px wide, Phone 390, centred on the bar's ground with a hairline around; Desktop fills the window as today.
- On a window under 768 px the switch is not drawn.

## PF1: where, how it breaks, which test?
- `pg_proto_shell_html()` (`includes/fn/prototype.php` 1409): the bar `nav.pg-proto-bar`, the frame `#pg-proto-frame`, the page's inline style and script. The script sets `data-size` on `body`; the choice is kept in `localStorage` `pg_proto_size`, read inside try and catch.
- The bar's four `btn btn-sm btn-outline` buttons and the new ones take a class of the page's own, `pg-proto-btn`, drawn as the look's outlined button from the page's `--pg-*` tokens; `tools/check_look_baseline.json` loses the file's entry.
- Breaks: comment mode's pins and the "Review this page" box at Phone (`designer/designer-prototype-comments-viewer.md`); the password form, which has no bar; the phone link (`prototype_phone_view.php`), left as it is.
- `tests/prototype_viewer_test.php`: the switch in the shell, none without pages; `php tools/check_look.php`.

## PF2: how is the screen put together? (board F2)
- "View" opens with the choice "Arrange by": "Flow" (today's bands) and "Site map".
- Site map: rows by clicks from the start page under the headings "Start", "1 click", "2 clicks" and so on, last "No link leads here". A page stands under the page that first leads to it, joined by a plain line; the selected page still draws its arrows.
- A page with pages under it carries at its foot a button with their number ("6 pages") and a caret. Folded, the branch is one stacked box "6 pages"; "Unfold all" shows in the map's top left corner while anything is folded.
- The shared column, the outside chips and the e-mail pages are not drawn, and View's "Shared parts" and "E-mail pages" are disabled; frames are not dragged; "Tidy up" is disabled with the tip "Pages are arranged by the site map."
- In both arrangements the Links tab's head says "2 clicks from Start" with the quiet link "Show the path".

## PF2: where, how it breaks, which test?
- `GC.order()` already answers `rank`, the breadth-first distance from the start. New pure helpers in `GC`: `tree(ids, edges, start)` (parent, children, depth) and its arrangement by levels with a folded set; nothing in them means page or link.
- `layout()` (PH 1005) takes `opts.arrange` (`tree`) and `opts.folded`; a link of a shared part or a widget counts as a link of each page that places it, as `problemsOf()` counts reach. Saved places are neither applied nor written in this arrangement.
- Kept in this browser: `pg_proto_arrange`, `pg_proto_fold_<style id>`. "Show the path" runs `pathOf()` (`designer/prototype-shortest-path.md`).
- Breaks: a loop of links, a page two pages lead to (the first in the strip's order is its parent), no start, a page reached only by a widget's next page, a search hit or picked link inside a folded branch (unfold first), zoom to a frame, a sketch page, two hundred pages (the cap on live pictures stays).
- Red first: `tests/graph_canvas_test.php` (`tree()` and the levels on a loop, two parents, an unreached box, a folded branch); `tests/proto_hotspots_test.php` (`layout()` as a tree: headings, no saved place applied); the Flows tests stay green untouched.

Related: docs/memory/plans/prototype-features.md, docs/memory/designer/designer-prototype-viewer.md, docs/memory/designer/prototype-arrangement.md
