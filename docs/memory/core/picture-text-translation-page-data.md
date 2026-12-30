---
name: picture-text-translation-page-data
description: On a page in another language the JSON-LD image and og:image:width/height describe the language's drawn picture, else the source's: which blocks, which size, the 1,440 px copy, no added query
module: picture_translation
---

## Which picture does a translated page's structured data name?
- The one the page itself shows (architect, 2026-12-30; leaving the JSON-LD out was the first version's scope, not a decision): the language's picture when its row is drawn (`pg_picture_tr_shown()`), else the source's. A waiting or out of date row, a copy in another folder and a binned source keep the source. Before, the JSON-LD named the source's cover on every `/tr/` page.
- `pg_picture_tr_data_walk()` in the page pass (`pg_picture_tr_page_apply()`, `picture-text-translation-page.md`): `image` and `primaryImageOfPage` of the JSON-LD Pinegrap writes in the head (a record's block, a product's), as an address, an ImageObject or a list of either.
- Left alone: the custom JSON-LD of a page or the site, a block not written byte for byte as `pg_jsonld_script_json()` writes it (a design's own), JSON-LD in the page's body, an Organization's or publisher's `logo`. An ItemList carries no picture.
- A cover taken from a rich text goes out as `https://host//name.jpg` (its `{path}` made absolute, `pg_first_image_url_from_html()`); `pg_picture_tr_url_name()` reads it as the same file. Before, neither og:image nor the JSON-LD of such an article followed the language.
- A copy opens to whoever may open its source (`platform/language-copy-asks-its-source.md`), and only a source already named is replaced, so no closed address is added and nothing is asked again.

## Which size goes with it?
- The named picture's own: `og:image:width` / `:height` and an ImageObject's `width` / `height`. No measured size: they are left out, never the source's.
- The 1,440 px copy (`?w=1440`, `platform/share-image-size.md`) follows the language picture's width: added when it is wider, dropped when it is not. An address with no size beside it (a product's gallery) keeps its query.
- `og:image:type` is written only for a share card, which has no language copy. Pinegrap prints no `twitter:image` (Twitter reads `og:image`); one typed into the meta tags turns with `og:image`, as every tag of the same address does (architect, 2026-12-30).

## What does it cost?
- No query of its own: a name only the JSON-LD gives joins the page's one query, and causes none on a page that shows no picture of the site. Such a name gets no waiting row, as only a picture a page shows is drawn.
- The source language's page never comes by the pass.

Tests: `tests/picture_translation_data_test.php`.
