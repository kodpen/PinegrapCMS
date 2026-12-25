---
name: workflow-tables-type-change-widgets
description: A Data table column's type change carries the Filter of the Data widgets that read it, names the pages the person may open and counts the others (wtable_retype_widgets.php)
---

## What happens to a Data widget's Filter when a column changes its type?
- Before, a Filter "Rate is at least 500" stayed `500` when Rate turned from Number into Money, and the page read it as 5.00: it showed every row from 5.00 up (issue #18899, PR #19578).
- `ws_wtable_column_retype()` converts it with the cells, in the same transaction, by the same converter as a flow's condition (`ws_wtable_retype_condition()`); other money decimals from the column's form alike. A failed write takes the whole change back (`not_saved`).
- Kept in `shared_components.system_region_config` (`table`, `where`). Settings of a widget that is another kind now are converted too: the kind can be switched back.

## Which pages count?
- `pg_shared_component_usage()`: every page that places the widget, inside another component too, drafts included (a page has one tree; a draft is a page in the Drafts folder).
- A Filter that does not convert refuses the change (`filters_not_converted`) while a page outside the Recycle Bin shows it. A widget only on binned pages or on none is converted as far as it goes; an amount money cannot keep is emptied, as in a rollup.
- `{{…}}` in a widget's Filter is plain text (no run fills it), so it never asks for `run_values`.

## What is the person told?
- Architect (2026-12-24): the change rewrites the filters and says so. A page is named only to whoever may open it in the panel (`ws_wtable_retype_page_may()`: folder edit right; a draft by the folder it goes back to), the others are counted; a refusal says that somebody who edits the site's pages has to look at it, without a name.
- Panel: the first send stops with `filters_carried`; the list and "Go on with the change" are those of the flows (`ws_wtable_retype_flows_html()`). A widget on no page is named to roles 0 and 1 only and stops nobody else.
- API: `pages` (id, name) and `pages_closed` in the dry run; a refusal is 422, field `type`. No yes is asked.
- After the commit: the audit trail as a save of the panel, a Site Log line a widget, and the stored pages made old (the workspace's own requests do not do that).

## Can a design open in the editor put the old Filter back?
- Save writes the component's tree, never its settings. A panel control reads the settings from the server, changes its own key and writes them, so the converted Filter stays.
- `_sdDataViewFit()` dropped a condition its old column list did not know: "Not ticked" becomes "is empty" when a checkbox turns into a number, and a panel drawn before showed every row after any click. It keeps `empty` and `not_empty` on a checkbox now.
- Left: Undo of "another table" in the same editor session brings back the Filter it held, and a type change between the panel's read and its write (two requests) is overwritten. Closing them needs a check of the stored settings in `update_config` (`includes/panel/shared_component.php`).

Tests: `tests/workspace_wtable_retype_widgets_test.php`, `test_data_view_panel_fit_keeps_an_empty_condition`.

Related: docs/memory/workspace/workflow-tables-type-change-flows.md, docs/memory/workspace/workflow-tables-column-type.md, docs/memory/designer/data-view-widget-panel.md
