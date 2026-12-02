---
name: structured-data-feed-quality-steps
description: Steps LD1 to LD5 of the plan structured-data-feed-quality: the home page's WebSite block, the ItemPage record type, the product page's blocks, the list pages' ItemList, the new-install default
---

## LD1: what does the home page write?
- `WebSite`: `@id` home address + `#website`, `name` (the site title), `url`, `inLanguage` (the served language), `publisher` as the Organization's `@id`. Search engines take a site's name from this block.
- `Organization` (`pg_build_organization_jsonld()`, `includes/fn/seo.php`) gains `@id` (home address + `#organization`); its logo becomes an `ImageObject` with width and height when the file row has them.
- Home page only, as today. Test: both builders, pure.

## LD2: what does a record page write?
- A fifth type in `pg_record_schema_types()`: `ItemPage`, for a record that is not an article (a room, a car, a project). `@type` ItemPage, `name`, `url`, `description`, `primaryImageOfPage`, `dateModified`; no headline, author or publisher. The `BreadcrumbList` stays. `custom_form_pages.schema_type` is VARCHAR(32): no schema change. BlogPosting stays the default.
- The article types gain `inLanguage` and `articleSection` (the labels of the record's category-role field, as `pg_sw_feed_categories()` gives them); `image` becomes `ImageObject` with width and height when known.
- The option "Item page" in both settings: `pg_page_form_schema_type_row()` and the designer's "Schema Type" select (`style_designer.src.js`, `_sdT()`, `node --check`); Turkish by `tools/tr_add.php`. Both opened on a sandbox.
- Tests: `tests/record_schema_type_test.php`; memory `platform/record-page-schema-type.md`.

## LD3: what does a product page write?
- `image`: the product's picture, then its gallery (`products_images_xref`, the order `includes/fn/product_feeds.php` reads it in), each once, files every visitor can open.
- `category`: the group trail (`_pg_catalog_product_group_paths()`), when the product sits in the page's group.
- `priceValidUntil`: only a real end date of the offer that gives the price; else left out. Today plus a year is invented data.
- `BreadcrumbList`: home, the catalog page whose list widget opens this detail page (found as `pg_record_list_page()` finds a record's list), the product. No list page: no block.
- A page whose address resolved a product writes `Product` even when it also carries a catalog list widget; today the list takes its place (`get_page_content.php`, where `$_pg_sw_item_widget` is null beside a list widget).
- `og:type` is `product` for a resolved product with no picture (the type is read from the picture's name today).
- The legacy 'catalog detail' block and `_pg_build_product_jsonld()` share the new parts. Red first; memory `designer/catalog-rss-structured-data.md`.

## LD4: what do list pages write?
- Catalog list: the `ItemList` is built from the products the widget shows on the page asked for, in the widget's order and count (today `sort_order` DESC, 60).
- Form list: the same `ItemList` (position, url, name) for the records the page's first list widget shows, when the list has a detail page, the form's type is not `none` and the list is public (`pg_sw_form_widget_public()`); a teaser detail page gives names and addresses only, which the list already shows.
- Tests: the two builders; memory as LD3.

## LD5: what does a new installation do?
- Poll 17 said yes (`workflow/decisions-made-product-137.md`): a last step of the installer (`pg_install_owed_keys()`, beside `image_preview`) sets `config.strutured_data` to 1 for a starter site; a running site and a restored backup keep their value.
