---
name: product-search-preview
description: "In search results" in the side preview of Create and Edit Product (updateSerp() in product_builder.js): what stands there while Web Browser Title or Web Browser Description is empty
---

## Which title and description does "In search results" show?
- What the product's page sends, by the rule of `pg_sw_page_item()` (`includes/fn/seo.php`), the visual-editor product page's title and meta description. A change there is made in `updateSerp()` (`assets/js/product_builder.js`) too.
- Title: Web Browser Title, else Product Name (`short_description`) as plain text, else Product ID / SKU (`name`). `og:title` is the same text.
- Description: Web Browser Description, else the start of Full Description as plain text, at most 160 characters, cut at a word with an ellipsis (`pageText()`, the twin of `pg_sw_item_text()`). Never the Product Name.
- With both empty the grey bars stay: the page then sends its own page's description, else the site's (Site Settings, SEO), which this screen does not know.
- A product with variants is saved as a product group whose page follows the same rule, so the preview is the same while variants are chosen. Create and Edit Product Group have no such preview.

## What was wrong before?
- An empty title showed the stock code ("TR-ELBE-01") and the Product Name stood as the description, so the owner believed a search engine shows the stock code.

## And a classic Catalog Detail page?
- It has no such fallback: with empty fields it sends the page's own title and description (`get_page_content.php`). The preview follows the visual editor's product page.

Related: docs/memory/ui/product-ease-round.md, docs/memory/platform/seo-meta-output-hunt.md
