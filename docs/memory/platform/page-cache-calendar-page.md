---
name: page-cache-calendar-page
description: Page cache: a page with a calendar is kept at its own address (FC7, PR #21910), which condition its event page has to meet, when the copy ends, why ?view= and ?date= are drawn each time
module: page_cache_event, page_cache
---

## When is a page with a calendar kept?
- While `page_cache_forms` is on, at the page's own address without a query: this month, the coming events or the day, as its settings say. `?view=`, `?date=` and `?calendar_id=` are drawn each time, invented values too, so nobody can fill the cache with months.
- Only when the events open on a designed page that finds its way back from the browser (`pg_page_cache_calendar_kept()`), or on no page. A calendar whose events open on a classic event page is drawn each time (`personal_calendar`): its copy would not tell the session the address that page prints. The classic calendar page is drawn each time too.
- "Back to Calendar" from there: `page-cache-event-address.md`.

## Whose page is the copy?
- A stranger's: the widget reads nothing of the visitor but the address and, for staff, the pencil, and staff get a page of their own.

## When does the copy end?
- At midnight, as every page: the marked day, the month shown and "the next day with an entry" are today's.
- "Coming events" and "Day with times": one second after the end of any date shown, when the list drops it. Where the places are shown, also when a sale closes (`pg_page_cache_calendar_ends()`).
- A month or a week without the places says nothing that changes inside the day. The number of places left waits for the lifetime.

## What was measured?
- The 57 starter sites, 2,197 addresses, CAPTCHA off: 2,191 kept with FC5 and FC7, 1,155 with the setting off. Out stay 4 posts with a guest comment form and 2 pages whose form has a fee (confirmed 1, 2026-12-27).

Tests: `tests/page_cache_event_test.php`. Related: docs/memory/platform/page-cache-starter-sites.md, docs/memory/ui/calendar-back-address.md
