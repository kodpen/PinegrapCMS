---
name: prototype-modern-steps-2
description: Plan prototype-modern, the detail of PM3 and PM4: what stops counting as a problem, widget settings read as next pages, a system widget placed once drawn inside its frame, the tests
---

## Where is the plan?
- `prototype-modern.md`. Code read 2026-11-29; `PH` is `assets/js/pg_proto_hotspots.js`.

## PM3: what stops counting?
- An address holding a field the server fills (`^^name^^` anywhere in it) is no hotspot in any source of `collect()` (PH 405): `href`, `attrs`, `btn`, `text`, custom HTML. Today one source lets `^^__field_file_url^^` through as broken; its field goes to `urls`.
- A system widget's own button: in `design()` (PH 640) a shared entry with a widget kind (`widgetKind()`) drops its `btn` hotspots without an address. With an address, or outside a widget, a button stays as it is.
- An e-mail page and the Page not found page are not "pages no link leads to". The view marks a page for `design()`: `email` from `_sdPageIsEmail()` (SD 97718), `notFound` when its tree holds a widget of kind `error_page`; `problemsOf()` (PH 2090) leaves both out of `unreached`.

## PM3: which settings are next pages?
- `WIDGET_LINKS` (PH 588) gains: `next_page_id`, `next_page_id_with_shipping`, `next_page_id_without_shipping`, `add_to_cart_next_page_id`, `add_button_next_page_id`, `skip_button_next_page_id`, `cart_page_id`, `shop_page_id`, `catalog_listing_page_id`, `catalog_detail_page_id`, `group_nav_page_id`, `terms_page_id`, `card_verification_number_page_id`, `address_type_page_id`.
- A key is added only when its renderer sends or links the visitor there; the PR names the line for each (`includes/fn/widgets_*.php`).
- Never a key ending in `_email_page_id`: that page is an e-mail, not a link.
- They are read-only arrows as today's widget settings (K2); `pg_proto_map_ids()` is asked for their pages.

## PM3: where does it break, and which test?
- A setting naming a page outside the design is a chip; one naming a page that is gone stays broken; 0, '' and settings that do not parse give nothing; two keys naming one page give it once.
- Red first: `test_proto_hotspots_widget_next_pages`, `test_proto_hotspots_problems_only_fixable`, a bound address in each source. On the sandbox design 29 warnings become about 4.

## PM4: when is a system widget no box?
- A shared entry with a widget kind that one frame places (one page, or one shared part) is left out of `design()`'s `shared`; its hotspots and `reaches` go to that frame as `widgets` (id, name, kind, hotspots, reaches, urls). Placed by two frames or more it stays a box.
- `layout()` (PH 1005) gives the frame their rows: label "Widget name › label", source `widget`; `listOf()` answers them apart, and the Links tab draws the group "From this page's widgets". A `reaches` row is read-only with the quiet link "Change in the widget's settings" (`_sdProtoOpenRow()`: the tab opened, the widget selected).
- Its links' marks stand on the page's own picture (`picRects()`); a row without a rectangle leaves from the frame's foot, as today.
- Drawing from a widget's own link writes into the widget's entry by `hrefPatch()` as today (K1); the "changes everywhere" warning (K3) is not shown for a widget placed once.
- View gets the switch "Shared parts" (`pg_proto_shared`, this browser): off, the column is not drawn; its links still count.

## PM4: where does it break, and which test?
- A saved `proto` place `s<id>` of a widget without a box is ignored, never deleted (K6).
- Everything that reads rows counts the widget's links for its page: the head's counts, `tabCounts()`, `canvasMarks()`, `brokenOf()`, `focusOf()`, search, `pathOf()`.
- Two placements on one page are one frame; a widget not yet loaded brings its rows when fetched (`_sdProto.seq`).
- Red first: `test_proto_hotspots_widget_part_of_its_frame` (placed once on a page, on two pages, once inside a shared part). On the sandbox design 91 boxes become about 47.

Related: docs/memory/plans/prototype-modern.md, docs/memory/designer/prototype-hotspots.md
