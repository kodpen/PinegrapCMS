---
name: install-baseline-census-classic
description: Census IB1: the classic sample site's page tables, what the two starter removal functions already empty, and what they leave (menus, login region, folders, files)
---

## Which tables hold classic page content? (counts English / Turkish install)
- Pages and looks: `page` 180 / 181, `style` 49 / 50, `pregion` 813 / 817, `cregion` 169, `menus` 2, `menu_items` 149 / 148, `login_regions` 1 (`site-login`), `folder` 25 of 27, `aclfolder` 0 / 34.
- Page types: `affiliate_sign_up_form_pages` 1, `billing_information_pages` 2, `calendar_event_view_pages` 6, `calendar_view_pages` 8, `catalog_detail_pages` 3, `catalog_pages` 5, `custom_form_confirmation_pages` 3, `custom_form_pages` 14, `express_order_pages` 3 / 2, `folder_view_pages` 1, `form_item_view_pages` 40, `form_list_view_pages` 52, `form_view_directory_pages` 2.
- More page types: `order_form_pages` 10 / 11, `order_preview_pages` 2, `order_receipt_pages` 4, `photo_gallery_pages` 7, `search_results_pages` 1, `shipping_address_and_arrival_pages` 1, `shipping_method_pages` 1, `shopping_cart_pages` 1 / 2, `update_address_book_pages` 1.
- Their rows: `calendar_event_views_calendars_xref` 17, `calendar_views_calendars_xref` 16, `form_list_view_browse_fields` 24, `form_list_view_filters` 9, `form_view_directories_form_list_views_xref` 18, `forms` 27 / 32 with `form_data` 218 / 299, `form_fields` 121 and `form_field_options` 104 with a page, `allow_new_comments_for_items` 0 / 3.
- Their text is the dump's language; none is carried, so IB3 needs none of it.

## Which do the two removal functions already empty?
- `pg_idt_remove_starter()`: every `page` and `style` of the starter, and by its `$gone` sweep every page-type table above, `pregion`, `forms` with `form_data`, the form fields of a page, the view xrefs, comments, search items, SEO rows; it zeroes the `config`, product, offer, campaign profile and event columns that named a page.
- `pg_idt_remove_starter_leftovers()`: the menu items whose page is gone (144 of 148 on the Turkish install), every unused common region (169), the empty starter folders (10 of 27) with their `aclfolder` rows.

## What do they leave that the baseline must still empty?
- `menus` (2) and the 4 menu items kept for the home page and a mega menu column: classic content, no template draws those menus.
- `login_regions` `site-login`: only classic styles name it; a template's login region is a widget (`login_region` in its tree), not this row.
- The folders still holding a file or a product: with files and products emptied, only folders 1 and 284 stay (`install-baseline-census-run.md`); the other 25 are named in the language and go.
- `files` and the sample rows they hold: `install-baseline-census-sample.md`.
- The layout files of `data/backups/english_default/layouts`, one a page: `pg_idt_remove_starter()` deletes them from `LAYOUT_DIRECTORY_PATH`; the baseline copies no starter file.

Related: docs/memory/platform/install-starter-leftovers.md, docs/memory/platform/new-site-census-leftovers.md, docs/memory/platform/install-baseline-census.md
