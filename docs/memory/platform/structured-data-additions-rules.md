---
name: structured-data-additions-rules
description: Rules an addition to the JSON-LD or the ?rss=true feeds keeps, what is left unbuilt (sameAs, FAQPage, ProductGroup, a feed per language), and where each block's memory is
---

## Which rules does an addition to the JSON-LD or a feed keep?
- Only data the site holds and the page shows (`structured-data-open-graph.md`); arrays through `json_encode`.
- It sits under the Structured data switch (`structured-data-switch.md`), writes nothing new for a site whose data lacks it, and adds no setting.
- A feed address a reader already follows keeps answering with the same items and guids.
- Legacy pages and designed pages go through the same builders.
- Architect (2026-12-01): set when the JSON-LD and the feeds of site, record, product and list pages were measured on a sandbox and filled in; that work landed as #12825 to #12989.

## What is not built?
- `sameAs`, address and phone on the `Organization`: no setting holds them for publishing.
- `FAQPage`; product variants as `ProductGroup`; a feed per language beyond what the language pass already serves.
- Each is left out, not a fault: building one is a new question for the architect.

## Where is each block written down?
- Home page `WebSite` and `Organization`: `home-page-website-jsonld.md`.
- Record page types, `ItemPage` among them: `record-page-schema-type.md`.
- Product page: `designer/product-page-jsonld.md`. List pages' `ItemList`: `designer/list-page-itemlist-jsonld.md`.
- Feeds: the channel in `designer/catalog-rss-structured-data.md`, pictures in `designer/feed-pictures.md`, full text in `designer/feed-full-text.md`, a feed for each list of a page in `designer/page-list-feeds.md`.
- Share picture size: `share-image-size.md`. The switch and a new installation's value: `structured-data-switch.md`.
- Faults hunted afterwards: `workflow/bug-hunt-areas-structured-data.md`.
