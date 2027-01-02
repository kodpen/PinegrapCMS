---
name: converted-record-own-layout
description: A converted form list or form item view page draws each record with the page's own layout: elements where they fit, its own HTML where not; what the widget's setting classic_row does
module: classic_record_layout, classic_record_row, layouts
---

## Which layout does a converted record page draw?
- The page's own: column `layout` of `form_list_view_pages` and `form_item_view_pages`, the list's `header` and `footer` around the records. Never the starter's row (#24374). Before, a converted page showed reference code and date in place of photo and text.
- The move and the editor's "Convert to design elements" and "Put a widget beside it" read it from one place, `pg_classic_record_facts()` (facts `record`); a page with no layout file gets a whole tree from `pg_classic_record_tree()` (seed key `layout`, twin `_sdClassicTreeSeed()`).
- The record's layout is read from collection A; a design on collection B is not handled.

## How does the HTML become elements?
- `pg_classic_layout_nodes()` builds a piece, draws it as the widget does, conditions in place (`_pg_crl_draw()`), and compares it with what the site wrote (`_pg_crl_canon()`, once with every condition met and once with none). Not the same: the piece is opened and its parts are tried. A part with no element stays as a Custom HTML block.
- Words beside an element on one line are elements too: bare text, printed without a `<span>` or an added space (`legacy-move-own-changes.md`), with a condition as well (#24384).
- What stays HTML: two elements with nothing between them (each is written on its own line, a space the site did not write), and the whole layout when it holds `{if}` or a condition that closes an element opened before it.
- `[[with ^^field^^||without]]` around whole elements becomes "Show only when" (has a value, is empty); inside a text it stays in the text.
- Measured 2027-01-02, the 180 stored layouts of both starting sites (collections A and B): 154 wholly elements. Printed with every condition met and with none, all are as written but one Turkish blog layout, where an empty link's space stands on its other side.
- PHP in the layout (`<?`): the page stays classic, "PHP in the record layout" in the dry run.

## What does the setting `classic_row` do?
- The conversion writes it into the widget; a widget made by hand has none and draws as before. `pg_classic_row_html()` then fills the row as the classic page does:
  - dates without a format as the classic pages print them, `%%Yes|No%%` on a check box, a file by its name (the layout writes `{path}`), an unknown name left as written;
  - a condition asks the stored value: a count not there yet is no value though 0 is drawn; in a list the record's link decides none;
  - a link of blank fields alone is not printed.
- The list also keeps its page's order: numbers as numbers (`order_by_numeric`), equal records oldest first, oldest first with no order set; its links (`/<list>/<name>?send_to=…`); its words for an empty list (an element shown under `no_records`); no staff pencil on a record.

## What is not done?
- Who sees the Edit link and an incomplete record: a page with "Allow submitter to edit" stays classic ([[converted-page-type-settings]]). The Edit link of a converted record page opens the panel's screen, for staff.
- The Back button a classic record page shows for `send_to`.
- The Advanced Search layout (`search_advanced_layout`): such a page stays classic.

Related: docs/memory/designer/legacy-types-causes.md, docs/memory/designer/layout-type-converter.md, docs/memory/ui/form-item-view-variables.md
