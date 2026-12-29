---
name: list-page-itemlist-jsonld
description: What a list page writes in its JSON-LD (2026.11.0): the catalog list's and the form list's ItemList follow what the widget shows
module: seo
---

## Which builders write a list page's ItemList?
- `pg_item_list_jsonld()` (`includes/fn/seo.php`): position from 1, `url`, `name` when not empty; an entry without an address is left out; null for none. `pg_catalog_list_jsonld()` (products) and `pg_form_list_jsonld()` (records) feed it. Tests: `tests/list_item_list_jsonld_test.php`.
- `_pg_build_catalog_listing_jsonld()` is the catalog builder for the Catalog widget and the classic catalog page alike.

## Which products does a catalog list name?
- Catalog widget: the products the widget showed on the page asked for, in its order and number (sort, page, search, filters, group), at the address its cards link to (the detail page, the automatic one too). The widget files them with `pg_jsonld_list_shown($widget_id, …)` while it draws; `get_page_content.php` reads the page's first Catalog widget's (lowest id). No product shown: no ItemList.
- Before: `sort_order` DESC, 60 at most, of the whole subtree, whatever the widget showed.
- Classic catalog page: the group's own products as `get_catalog()` lists them while browsing (`sort_order` ASC, then name); none while it shows search results.
- Classic catalog detail page showing a product group: `pg_catalog_group_list_jsonld()`, each product at `/<detail page>/<address name>`; a product without an address name is left out (it was written as the bare detail page).
- A product address on a page with a Catalog Detail widget writes the Product block instead: [[product-page-jsonld]].

## When does a form list write an ItemList?
- `pg_sw_form_list_jsonld()` (`includes/fn/widgets.php`): the records the page's first form list widget showed on this request, each at its record page's address (`pg_sw_record_url()`, pretty or `?r=`), named by the form's RSS title fields (`pg_sw_submitted_form_rss_text()`), each field in the page's language: [[structured-data-open-graph]].
- Only when the list is public (`pg_sw_form_widget_public()`), has a record page (`pg_sw_list_detail_target()`), and the form's schema type is not `none`. A record page behind sign-in still gets names and addresses: the list shows them already.
- Not on a page with a record view (`form_item_view`) or one that writes a Product block: such a page describes its one item.

## What gates all of it?
- The Structured data switch (`STRUTURED_DATA`), a public page, not edit mode. No setting. Added by PR #12883 (LD4 of plan structured-data-feed-quality).
