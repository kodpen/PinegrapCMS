---
name: bug-hunt-areas-structured-data
description: Bug hunt of the JSON-LD site pages write after plan structured-data-feed-quality (2026-12-02): three faults fixed, what was read clean, what is left as it is
module: seo
---

## What was the area?
- The JSON-LD as LD1–LD5 and TP1 left it: the home page's Organization and WebSite, a record page's schema type (BlogPosting, Article, NewsArticle, ItemPage, none), the product page's Product and BreadcrumbList, the catalog and form lists' ItemList, the Structured data switch and its install step (`includes/fn/seo.php`, `includes/fn/widgets_catalog.php`, the JSON-LD parts of `get_page_content.php`).
- Not read: the `?rss=true` feeds (RF3, RF4 open) and the head tags (hunted in #11459, `bug-hunt-areas-seo-meta-output.md`).

## What did it fix? ("[iş] Bug hunt — structured data of site pages")
- A blank site title (Site Settings saves one) wrote `"name": ""` on the Organization and WebSite, an unnamed publisher on every article and dropped the home step of both breadcrumbs. `pg_jsonld_site_name()`: the title, else the host.
- The classic catalog detail page described a product with a full description but no meta description as "No Description", and both Product builders wrote that stand-in for a product with neither. `pg_product_jsonld_description()` in both; none: no `description`.
- A classic catalog detail page showing a product group listed a product without an address name at the detail page's bare address. `pg_catalog_group_list_jsonld()` leaves it out.

## What was read clean?
- Escaping (`pg_jsonld_script_json()`, custom blocks re-encoded), the schema type list and its readers and writers, `none` writing neither block nor breadcrumb, ItemPage's properties, articleSection, ImageObject sizes.
- priceValidUntil only from the offer that gives the shown price; availability for out of stock and back order; gallery pictures only from public files; category from the page's group.
- The language pass rewriting `url`/`@id`/`item` and `inLanguage`; the switch gating every block, edit mode and e-mail; the install step and its guard.
- The form list's ItemList: public list, record page, schema type not `none`, not beside a record view.

## What is left as it is?
- A record with no picture gives its article `image` (ItemPage: `primaryImageOfPage`) the site's default share picture, a picture the page does not show. Changing it is product behaviour: a question for the architect.
- A site's own JSON-LD (Settings or page) beside the built Organization writes both; no merge.
- The Catalog widget's ItemList names a product without an address, or a list without a detail page, at `<list page>?pid=`, while its card links to `#` (kept by LD4's test).
- The Product block's name: the Catalog Detail widget reads `products.title` first, the classic page and both lists the short description.

Tests: `tests/seo_home_jsonld_test.php`, `tests/product_jsonld_parts_test.php`, `tests/list_item_list_jsonld_test.php`.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/platform/structured-data-open-graph.md, docs/memory/designer/product-page-jsonld.md
