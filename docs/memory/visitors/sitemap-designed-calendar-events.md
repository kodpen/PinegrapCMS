---
name: sitemap-designed-calendar-events
description: Calendar events in sitemap.xml (#20824), of a designed page's calendar widget and of a classic calendar page: which are listed, under which address, how doubles are avoided
module: seo, widgets, calendar, sitemap_calendar_events
---

## Are the events of a designed calendar page in sitemap.xml?
- Yes, since #20824 (`includes/fn/sitemap_calendar_events.php`, loaded by `get_sitemap_info.php` alone). Symptom it fixed: only the classic calendar view page had a loop there, so a site built in the visual editor listed none of its events.
- The widgets are found by `pg_sitemap_list_widgets('calendar_view', …)`, as the record lists are; the event page is the one the calendar's own links open, `_pg_sw_calendar_event_page_id()`, which `_pg_sw_calendar_event_page_url()` reads too.

## Which events are listed?
- Published ones in a calendar the calendar page shows and in a calendar the event page answers for (they may be two calendars of the event). The second half holds for the classic event view page too (`calendar_event_views_calendars_xref`): it refuses the others, and before #20824 the sitemap named those dead addresses.
- The calendar page must be listed itself: public, site map switch on, not noindex. A designed event page must be public and not noindex and carry the calendar event widget; its site map switch is about the bare page, as for records (`sitemap-listed-pages.md`). A classic event view page needs the switch on as well.
- Past events are listed. None while Calendars is switched off, none behind a page in Drafts or the Recycle Bin.

## Under which address?
- `?id=<event>` on the event page, once per event, not once per date.
- A repeating event whose first date was removed: `?id=` answers 404 (`commerce/event-page-head.md`), so its first date that takes place is named, `&recurrence_number=<n>`; none when every date was removed.

## What if several calendars show one event?
- The calendars are gathered by event page first, so two calendars that open one page list its events once.
- With different event pages the classic pages come first, then the designed ones, oldest page first; a designed event page adds only the events no page before it lists. Two classic event pages still list an event each, as before.

## What does it cost?
- One query per event page and one for the removed dates, none per event. Sandbox, classic and designed calendar together: 81 queries at 5 and at 5,000 events (69 to 71 before), about 22 and 40 ms (the same before), 5.2 MB instead of 2.4 MB for 5,000 events, for twice as many addresses.
- Test: `tests/sitemap_calendar_events_test.php` runs `get_sitemap_info()` over SQLite.

Related: docs/memory/visitors/sitemap-listed-pages.md, docs/memory/commerce/event-page-head.md, docs/memory/visitors/sitemap-cache.md
