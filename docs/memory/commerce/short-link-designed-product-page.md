---
name: short-link-designed-product-page
description: Which pages a short link to a product or product group may open (old catalog types, designed pages with the Catalog or Catalog Detail widget), the save check, the note when none fits
module: picker, short_link_list_edit
---

## Which pages does a short link to a product offer?
- Catalog Detail Page: the pages of the type `catalog detail` and the designed pages (type `standard`) with the Catalog Detail widget. Catalog Page: type `catalog` and the pages with the Catalog widget.
- One reader: `pg_sw_widget_pages()`, which `pg_sw_auto_catalog_detail_page()` uses. `pg_picker_page_widget_kinds()` names each kind's widget, `pg_picker_widget_page_ids()` reads its pages, `pg_picker_pages_where()` adds them beside the types; folders, the Recycle Bin and a role 3 user's rights stay as they were.
- Symptom before (#19414, PR #19533): on a site made with a design template no page was offered, so a product could be reached only by a typed URL, which does not follow a new address name.
- The kinds are shared: a classic catalog or search results page's Catalog Detail Page field offers the designed pages too.
- A binned designed page is not listed with its mark, as a binned page of the old types is.

## What does it cost?
- The reader goes through the page trees once per request: about 120 ms with 5,500 pages on a sandbox. Only these two kinds, the short link screens and the save check of a product or group link ask it.

## Which pages does the save take?
- `pg_short_link_form_page_problem()`, for the classic screens, quick edit, the File Manager window, its Duplicate, the external API (MCP) and the assistant: a page the pickers do not offer is refused. Before, any page was taken and the product did not show.
- A designed page with the Catalog Detail widget alone answers 404 for a product group of the display type Browse, so it is taken only for a Select group; a page of the type `catalog detail` opens both.
- What a link already has (same type, page and group) stays. A CSV import makes URL links only.
- Not checked: a Catalog Detail widget kept to one product group answers 404 for a product outside it.

## Which field holds a designed page of a product group link?
- `pg_picker_page_works_as()` says `catalog` or `catalog detail` for a designed page (a page with both widgets is a catalog); the edit screen, the File Manager window and quick edit give it to `pg_short_link_form_values()` / `pg_short_link_page_slots()` as the page's type.

## What if no page fits?
- A line under the field (`pg_short_link_form_page_note()`) names the widget and the page type that are missing.

Tests: `tests/short_link_designed_page_test.php`.

Related: docs/memory/commerce/short-link-recycle-bin.md, docs/memory/ui/list-table-quick-edit-short-links.md, docs/memory/ui/picker-page-fields-screens.md
