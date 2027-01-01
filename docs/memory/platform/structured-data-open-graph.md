---
name: structured-data-open-graph
description: Rules for JSON-LD and Open Graph (2026.4.4): no invented data, json_encode only, custom JSON-LD, merchant parts, OG image resolvers.
---

## What may structured data contain?
- Never invented data: `review` / `aggregateRating` are not written without real review data. Google `offers` alone is enough; a Rich Results Test warning is not an error.
- `aggregateRating` comes only from `pg_review_aggregate_jsonld()` (verified reviews, on the page that shows them with stars): `docs/memory/commerce/product-reviews-verified.md`.
- BlogPosting `author` (`pg_submitted_form_author_name()`) follows the form's Schema Author choice (`custom_form_pages.schema_author`, 11.0.53): the contact (default), the site as an Organization with `url`, or a form field (`field:<id>`). Never `user.user_username` (half a credential). No name: the site's Organization. The site author and the `publisher` carry the home page's Organization `@id` (`home-page-website-jsonld.md`).
- Author test: `tests/seo_author_name_test.php`. Visible byline: `designer/submitted-form-system-fields.md`, `designer/designed-page-comment-names.md`.
- JSON-LD is always an array + `json_encode()`. Never string concatenation: one quoted product name invalidates the whole block.

## How is custom JSON-LD handled?
- `page.custom_jsonld` + `config.custom_jsonld`: validate with `json_decode` on save; on output decode -> encode (`pg_custom_jsonld_block()`), the `/` escape makes a `</script` break-out impossible. Never echo the text as is.
- The page's block is written from the visual designer (Settings > Search Engines > Structured Data, #582): `pg_page_custom_jsonld_check()` keeps the trimmed text only when it is an object or a list of objects that each name an `@type` (or an `@graph` of typed items), at most 64 KB.
- `pg_designer_save_page()` refuses the whole save in its dry run with a sentence naming the page (`pg_page_custom_jsonld_message()`); the editor shows the same verdict as it is typed (`_sdJsonLdCheck()`, the JS mirror). Copied by duplicate page and duplicate design.
- The SEO save (`includes/settings/seo.save.php`) marks invalid site JSON-LD (`mark_error('custom_jsonld')`, dialog `status: 'invalid'`) before a column is written.

## Which rules apply to OG images and merchant data?
- In the `media` field the value decides (`pg_resolve_submitted_form_og_image`): a video address is NOT og:image; in rich text the first http(s) `<img>`, a pasted `data:` one is skipped (#4870).
- Offer price and availability: `pg_product_jsonld_price_cents()`, `pg_product_jsonld_stock()` in both builders (#11459; a pre-order: [[preorder-said-everywhere]]).
- Merchant parts (`pg_product_merchant_jsonld_parts`) only when `shippable = 1`: typed ([[shop-country]]), else from the methods ([[shipping-markup-from-methods]]); both production paths (legacy block, `_pg_build_product_jsonld`) go through the same helper.
- OG image resolvers use `SELECT *`: `files.image_width/height` came in 4.4, naming the columns breaks the query on an old DB.
- Every resolved image address passes `pg_normalize_url_slashes()`. A stored address can carry a double slash (`http://host//x.jpg`). A new OG / JSON-LD address source too.

The switch, when JSON-LD is silent and a new installation's value: `platform/structured-data-switch.md`.

## In which language are a page's head and JSON-LD?
- The page's: `<title>` and the title and description metas by the language pass (`pg_tr_render_db_html()`). The pass leaves scripts alone, so a block says its words itself: the record page's by `pg_tr_data_text()`; the product's name, description and category, its breadcrumb and every ItemList by `pg_jsonld_page_text()` (`seo.php`), which finds a text as the pass does. A text the page shows untranslated stays so.
- Its pictures: [[picture-text-translation-page-data]].
- Never translated: SKU (also as the name of a product with no title), GTIN, brand, prices, the site's name, the feeds. The language's map is read once: no added query. Tests: `tests/structured_data_page_language_test.php`.
