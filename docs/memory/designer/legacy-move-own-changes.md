---
name: legacy-move-own-changes
description: What the bulk move adds to a page by itself: no div around content, no span around text, no line break in menus or beside inline parts (_bare, _tight); what is left is srcset rounding
module: designer, legacy_to_designer_run, legacy_region_starters
---

## What is the rule?
- Architect (2027-01-01): the moved page is drawn as the classic page was. A page's content becomes nodes the editor can select, but the page prints only what the classic page prints.

## How is a node printed without its element?
- `_bare` on the block that holds a region's content (the `_editable` div) and on a text run: `_pg_node_is_bare()` (`includes/fn/designer.php`) prints what is inside, without `<div>` or `<span>`. Set by `pg_di_common_region_tree()` and `pg_di_node()` for classic content only (`$ctx->bare_img`).
- Any setting given in the editor (class, id, style, attribute, binding) draws the element again; a note, a lock, a name or "Show only when" does not.
- A bare run carries its own spaces, so nothing is written beside it. A condition's markers stand after the line break of what they hold: `_pg_cut_line_end()` takes it out from there, or "No.**7**" read "No. 7" when one of the two had a condition (#24384). `pg_di_keeps_edge_spaces()` keeps the space at the edge of an inline element (`<strong>Price: </strong>19`).

## Where are line breaks left out?
- `_tight`, the number of children, on an element the classic page writes without white space between its parts: a line break after an icon the theme puts in front is a space. With another number of children (a part added or taken out in the editor) the line breaks are back, so words do not run together.
- `_tight` = `all` on the lists and items of a moved menu (`pg_lrs_kind_tree()`): none between them nor around them.

## Does the editor show it?
- The canvas and the code view keep the `<div>`, the `<span>` and the line breaks: they are what is selected and edited there. In a theme that styles every `span` a line on the canvas may stand about 1 px lower than on the page.

## What about pages moved or built before?
- They have neither mark and are printed as before, also by Rebuild Page HTML. To get it: back to classic and move again (`legacy-moved-look.md`).

## What did it look like before?
- `coming-soon`: the form 24 px nearer to the text (the theme's rule for a last paragraph). Turkish site: each line with text beside an element 0.7 to 1.5 px taller (`i,span{vertical-align:middle}`), price tables 3 px to the left, the open menu's columns 3.7 and 7.3 px to the right, a title on `site-search` 3 px to the right.

## What is left?
- Measured 2027-01-02, signed out, every page of both starting sites, no type converted. The same: English site 180 of 180 at 1,440 px, 177 at 390; Turkish site 180 of 181 and 177.
- On a phone: a picture's `srcset` file rounds to another height, 1 px or less, not counted as a change (home-agency, home-product, home-software on both sites, home-1 on the Turkish one).
- At 1,440 px: home-giftshop (Turkish), whose parallax picture differs between two shots of one copy.
- A closed menu's hidden columns stand at either of two places 4.4 px apart, in classic and moved alike: the theme's script measures them while the page loads.

Related: docs/memory/designer/legacy-types-causes.md, docs/memory/designer/legacy-types-measured.md, docs/memory/designer/legacy-moved-look.md
