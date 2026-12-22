---
name: widget-parts-selectable
description: Plan (owner 2026-12-20): system widget parts still drawn as one piece are opened into elements picked in the tree, the HTML and by a click; census done (WS1), opening steps WS2-WS9, one at a time
---

## Why?
- Owner (2026-12-20, channel message 4725): the Data widget's "Data view" part goes against the Studio's component logic: every piece of it is to be picked in the Overview tree, in the HTML view and by a click. It and the system widgets like it are found and corrected.
- It continues the opening of closed blocks (`designer/canvas-closed-blocks.md`, decisions product-48 and product-54). The census of 2026-12-21: `designer/canvas-closed-blocks-census-2.md` (to open) and `-census-2-kept.md` (open already, or kept by a rule).

## What does every opening step keep?
- The rules of "Which rules does an opened block keep?" in `designer/canvas-closed-blocks.md` and `designer/system-widget-change-checklist.md`; read the census line of its part first.
- The part stays the wrapper and stays required where it is today. A saved page keeps its one piece and its output until "Convert to design elements" on the part's panel; a newly placed widget gets the tree.
- The tree's output is compared with today's in a test. A form with its token, a script's hook attribute (`data-pg-…`) and a field name that carries an id stay as the server prints them: such a piece is one kept node inside the opened tree.
- A list the part needs and `SW_LIST_SOURCES` lacks is added as a list source; no schema change, a need for one goes to the architect.
- The canvas draws the designing person's own rows where it does today. The PR writes its file in `designer/` and corrects `canvas-closed-blocks-widgets.md`.

## Which steps are there?
- The steps meet in `style_designer.src.js`: each waits for the one before it, and WS2 for WB2 of `plans/widget-options-beside-part.md`.
- WS2 (M) The Data widget's chart. The table is open already. `figure.pg-data-view` becomes a tree: the heading as a text element, the drawing as one element sized as a picture, the legend as a list of the series (mark and name), the empty words as a text. A converted chart's drawing is made without the heading and the legend inside it; axis labels stay in the drawing, they are data. Corrects `data-view-widget.md` and `bound-section-part-canvas.md`.
- WS3 (M) My Account: `tickets` (the list `account.tickets` exists) and `requests` (its list source is added).
- WS4 (M) My Account: `referral`: the reward sentence, the link box with Copy, the share links, the two totals, the rows, the empty line.
- WS5 (M) Shopping Cart: `applied_offers` and `payment_periods`, by cart lists of their own, as Order Preview opened its twins. Catalog Detail: `product_lines` and `keywords`.
- WS6 (M) Shipping Method: `recipient_items`; the Remove link with its token is a kept node.
- WS7 (M) Shipping Address: `verified_addresses`; the selects keep `data-pg-sa-v`.
- WS8 (M) Order Form: `recurring_schedule`; the field names keep the product id.
- WS9 (L) My Account: `volunteering`, the read pieces of a programme's card (name, state note, next shifts, shifts offered, hours, documents); every button stays a kept form.

## What stays closed after the census?
- `group_tree` in Catalog and Catalog Detail: a nested tree made from the request; neither is opened.
- The parts `-census-2-kept.md` lists under a rule. The HTML values drawn whole (`__item_form_data_html` and the like) and the kinds with no section part were not weighed: a later census, not this plan.

## Close-out
- By the architect, after WS9: the two census files folded into `canvas-closed-blocks-widgets.md`, "What stays closed" in `canvas-closed-blocks.md` corrected, this file deleted.

Related: docs/memory/workflow/decisions-made-product-269.md, docs/memory/designer/canvas-closed-blocks.md, docs/memory/designer/data-view-widget.md
