---
name: structured-data-feed-quality
description: Plan (owner 2026-12-01): what the JSON-LD and the ?rss=true feeds of site, record, product and list pages lack, measured on dev.pinegrap.com; steps LD1-LD5, RF1-RF4, IM1, TP1
priority: 6
---

## What is asked?
- Owner (2026-12-01, agent channel): are the JSON-LD of the site, breadcrumbs, articles, products and product lists and the RSS feeds complete, how do several system widgets on one page behave, do pictures reach them well.

## What was found (designed pages, structured data on)?
- A new site prints no JSON-LD: `config.strutured_data` defaults to 0 and no install step sets it.
- Home: `Organization` with name and url (logo when set); no `WebSite`.
- Record page: `BlogPosting` and a 3-step `BreadcrumbList`. No built-in template sets `schema_type`, so a room or a car is a BlogPosting.
- Product page: `Product` with one picture, an offer and `priceValidUntil` of today plus a year; no breadcrumb. A product with no picture gets `og:type` website.
- Lists: a catalog list writes `ItemList` (position, url, name) in `sort_order`, 60 at most, whatever the widget shows; a form list writes nothing.
- One feed per page: record widget, then form list, then catalog list, then product; of two lists the first. A record page's feed is its form's list under the record page's title.
- Feeds: no `atom:link`, `lastBuildDate`, author or full text; one `<enclosure>` (the first media field), one `g:image_link`.
- Pictures go by their own address, the original; WebP reaches a reader only by negotiation there. Sample photos have no extension, so sample records carry no picture.

## Which rules hold?
- Only data the site holds and the page shows (`platform/structured-data-open-graph.md`); arrays through `json_encode`.
- Every addition sits under the Structured data switch and writes nothing new for a site whose data lacks it. No setting is added.
- A feed address a reader already follows keeps answering with the same items and guids.
- Legacy pages and designed pages go through the same builders.

## Which steps?
- LD1 (S) Home page: `WebSite` beside `Organization`.
- LD2 (S) Record pages: the `ItemPage` type, language, section and picture sizes.
- LD3 (M) Product page: gallery pictures, category, breadcrumb, real price end date, `og:type`.
- LD4 (S) Lists: the catalog `ItemList` follows the widget; a form list writes one.
- LD5 (S) A new installation starts with structured data on.
- RF1 (S) Feed channel: self link, build date, 304, author; a record page's feed is named after its list page.
- RF2 (M) Feed pictures: Media RSS for every media field, the product gallery.
- RF3 (S) Full text in a feed by a field role; a migration step.
- RF4 (M) A page with several lists announces each list's feed.
- IM1 (S) Share pictures wider than 1,440 px go out as their 1,440 px copy.
- TP1 (M) Built-in templates: `ItemPage` for forms that are not articles, sample photos with an extension. After LD2.

## Which order?
- LD1, LD3, LD4, RF1 and IM1 touch different places and may run together; LD3 and LD4 both edit the widget block of `get_page_content.php`: one after the other. LD2 after IM1 (both write a record's `image`). RF1 to RF4 one after the other, RF2 also after LD2 (their picture list). TP1 after LD2. LD5 never beside another open installer PR.
- Details: `structured-data-feed-quality-steps.md` (LD), `-steps-2.md` (RF1-RF3, IM, TP), `-steps-3.md` (RF4).

## What waits for the owner?
- Nothing. Polls 17 to 19 (2026-12-01) said yes: `workflow/decisions-made-product-137.md` (LD5), `decisions-made-schema-61.md` (RF3), `decisions-made-product-138.md` (RF4).

## What is not built?
- `sameAs`, address and phone on the Organization (no setting holds them for publishing), `FAQPage`, product variants as `ProductGroup`, a feed per language beyond what the language pass already serves.

## Close-out
- The architect deletes the four files once the steps have landed; the rules move to `platform/structured-data-open-graph.md` and `designer/catalog-rss-structured-data.md` with each PR.
