---
name: structured-data-feed-quality-steps-3
description: Step RF4 of the plan structured-data-feed-quality: a designed page that carries several lists announces a feed for each list, and the address each of those feeds answers at
---

## RF4: which feeds does a page announce?
- Poll 19 said yes (`workflow/decisions-made-product-138.md`): a page announces one feed for each public list it carries, each named after its list.
- `get_page_content.php` fills `$rss_feeds` with one entry for every form list and catalog list widget of the page, in page order. The title is the list's own name: the form's for a form list, the group's for a catalog list (the priority `designer/catalog-rss-structured-data.md` gives).
- A list that is not public (`pg_sw_form_widget_public()`) or is filtered by the viewer gets no entry, as today.

## Which address does each feed answer at?
- The first list keeps the page's `?rss=true`: a page with one list announces exactly what it announced.
- A further list's feed is the page's address with `rss=true` and `list=<the widget's id>`; `get_page.php` answers it from that widget, through the builders the first list uses.
- Without `list`, or with an id the page does not carry, the answer is today's: the same items and guids. A catalog list's drill segment stays in the address.
- A record page and a product page announce what RF1 left; a legacy page carries one list and is not changed.

## What does the PR carry?
- Tests: the feeds listed for a page with two lists, with one list, with a list that is not public; the answer for an unknown `list`. `tests/form_feed_items_test.php` is the neighbour.
- A page with two lists read on a sandbox: both `<link rel="alternate">` lines, both feeds. Memory: `designer/catalog-rss-structured-data.md`.

Related: docs/memory/plans/structured-data-feed-quality.md, docs/memory/workflow/decisions-made-product-138.md
