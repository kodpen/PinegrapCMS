---
name: forms-list-by-name
description: Submitted Forms by form name: one chooser entry per name, a link naming one page, the Page column and filter, field filters and export columns matched by field name
module: submitted_form_list
---

## What do the form chooser and the advanced filters' form list offer?
- One entry per form name (`pg_submitted_form_list_groups()`, pure): the page forms of one name, a form widget on several pages (`designer/custom-form-shared-name.md`), are one entry "Name · N pages" with their submissions added up (`pg_submitted_form_list_group_total()`). Built by FN3 (#13728).
- Named as its lowest page id writes the name, as the dashboard's bar is (#15050; it took the first-sorted page's spelling).
- Names match by trimmed text without case, as the widget and the dashboard's "By form" match them. A binned form joins only the binned forms of its name; a form without a name and a gone page (`submitted-form-filter-gone-pages.md`) stay entries of their own with their old label.
- An entry's value is its page ids in ascending order joined with commas, in `custom_form` and in a box of `custom_forms[]`. `pg_submitted_form_list_page_ids()` reads a pick; `pg_submitted_form_list_defaults()` sorts `custom_form`, sends it to [All] when one of its pages is not offered, and turns `custom_forms` into page ids.
- A name's box in the advanced filters is checked while one of its pages is checked.

## What does a link naming one page open?
- That page's submissions: `?custom_form=<page id>` narrows to the page. The chooser gets an extra entry for it after its name's entry, labelled with the page's own label (`pg_submitted_form_list_chooser()`), so it shows what the list holds.
- The dashboard's "By form" row for a name on several pages opens the advanced filters with the pages checked (FN2, `ui/dashboard-v2-forms-card.md`); they show as the one box of the name.
- A link turning the advanced filters on with `custom_forms[]` keeps those boxes (`pg_submitted_form_list_advanced_toggle()`'s `$boxes_sent`); before #15050 that row opened with every form ticked.

## What changes while the list holds several pages?
- `pg_submitted_form_list_narrowed_forms()` gives the pages. With more than one: the column "Page" after "Custom Form" (`page.page_name`, not sorted) and the toolbar select "Page" ([All pages] or one page, session key `form_page`), beside the chooser in its form; changing the chooser empties it.
- `pg_submitted_form_list_page_pick()` applies `form_page` only when it is one of the narrowed pages; with a page picked the Page column is not shown.
- Create deep links to a page only when the list holds one page (one form, or the Page pick).

## How are the field filters matched?
- The checked pages' fields (`pg_submitted_form_list_field_rows()`, no information block or upload) become one box per field name of a form name (`pg_submitted_form_list_field_boxes()`, pure). The box is `form_field_<id>` of the first checked page's field; its value filters that field's namesake on every page of the box (`pg_submitted_form_list_field_filters()`). A value kept under another page's field id is not read.
- The screen and `pg_submitted_form_list_filter()` build the boxes from the same pages in the same order.

## What does the export hold?
- The rows of the list. Its field columns (`pg_submitted_form_export_fields()` with the list's pages, `pg_submitted_form_export_merge()`, pure): the first page's fields in its order, then each other page's fields whose name is new; a column holds every page's field of that name. No page column: the import reads the fixed leading columns (`submitted-form-import-export.md`).
- The browser still refuses [All] and more than one checked box; a name's box counts as one.

## Where is it tested?
- `tests/submitted_forms_by_name_test.php`: the entries, the link's entry, the defaults, the conditions for a name and the Page filter, a field filter across two pages, the export columns, the Page column.

Related: docs/memory/designer/custom-form-shared-name.md, docs/memory/ui/submitted-forms-export-columns.md
