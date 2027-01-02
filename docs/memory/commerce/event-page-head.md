---
name: event-page-head
description: The head of a designed event page: canonical address, title and description per event and date; 404 for a date that is not there, noindex for the bare page (#20674)
module: seo, widgets
---

## Which address does an event's page name?
- The page with `?id=<event>`, and `&recurrence_number=<n>` for a later date of a repeating event, in the canonical link and `og:url`. The first date, and any number on an event that does not repeat, is the bare `?id=`. Other query parts are left out.
- Before, every event and date named the page alone (`/calendar-event`), so search engines and shared links took them all for one page. The classic calendar event view page always kept its `id` and `recurrence_number`.
- A canonical address typed for the page itself no longer goes to its events.

## Which title and description?
- The event's name, and its short description, else the start of its full description. With neither, the page's own description stays.
- On a classic event page both stay the page's own.

## Where is it decided?
- `pg_sw_page_item()` (`includes/fn/seo.php`) answers type `calendar_event` for a page whose widget may show the event: its calendars allow it, it is published, and the date takes place (`pg_calendar_event_occurrence_takes_place()`). A record or product in the address goes first.
- Visitor statistics land an event on the page's name as before: `pg_visitor_record_landing()` takes records only.

## What does an address without a shown event answer?
- `?id=` of an unknown event, one off the site, one of another calendar, or a removed date: the widget's not-found text with 404, `noindex` and no canonical link (`pg_sw_item_missing()`), as a record's. Before, it answered 200 and could be indexed. A page converted from the classic type ends in the error page with classic's 200 (`designer/legacy-converted-outside-flow.md`).
- No `?id=`, on a page built in the designer (one converted from a classic event page answers 404: `designer/legacy-converted-outside-flow.md`): 200 with `noindex` (`pg_sw_item_view_bare()`), also when a calendar stands on the same page; sitemap.xml leaves such a page out too (`visitors/sitemap-listed-pages.md`).

Tests: `tests/event_page_head_test.php`. Related: docs/memory/visitors/item-view-bare-noindex.md, docs/memory/commerce/calendar-reserve-occurrence.md
