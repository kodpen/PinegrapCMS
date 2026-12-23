---
name: names-in-order-second-round
description: Which lists of names were moved from byte order (strcmp, asort, natcasesort) to the language's order in the second round, and which byte orders were looked at and stay
---

## Which lists follow the language's order now?
- Reports whose equal figures go by name: the sales map, volunteer hours, walk-in queue, delivery scorecard, survey results (screen and API), application states, cart recovery, lead topics, feedback words, Search Console queries.
- Pick lists and lists: volunteer places, booking staff and deposit products, Xero and QuickBooks accounts, digest channels, flows to run, pages of a shared component, library items and groups, unused design parts, forms and transfers of the privacy centre, translation uses.
- The tag cloud's keywords: the widget (`pg_tcw_rows()`) and the classic region (`get_page_content.php`) are one list drawn twice and change together.
- Workspace: applications in the @ picker, a channel's people by state, project headings of the Memory tab.
- The compare is `pg_geo_label_compare()`; its third argument `true` where the list was in natural order before ("Depo 2" before "Depo 10"). Test: `tests/panel_names_alphabet_test.php`.

## Which byte orders stay, and why?
- Keys, codes, dates, signatures, file names, page addresses, lock names, @handles and carrier services: no reader looks for a letter there, or the order must be the same in every language.
- `pg_catalog_browse_sort()` without intl, `ws_palette_people_order()`, `pg_rec_content_fold()`, `ws_wtable_sort_key()` and `pg_sw_list_sort_key()` place the Turkish letters themselves.
- `pg_image_draw_data_compare()` is the twin of the script's `dataCompare()`: both change together or neither.
- `pg_application_ranking()` orders categories as `edit_application_program.php` does again after it; the two change together.

Related: docs/memory/core/names-in-alphabet-order.md, docs/memory/ui/list-label-sort.md
