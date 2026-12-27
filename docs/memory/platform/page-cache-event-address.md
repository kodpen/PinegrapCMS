---
name: page-cache-event-address
description: Page cache: which address of a calendar event's page is kept (?id=N, ?id=N&recurrence_number=M), when its copy ends, what marks it, how "Back to Calendar" works from a copy (PR #21910)
module: page_cache_event, page_cache
---

## Which address of an event is kept?
- While `page_cache_forms` is on: `?id=5`, and `?id=5&recurrence_number=2` for a repeat, letter for letter as the calendar and the sitemap write it, on a page whose Calendar Event widget shows that event. Off: every event page is drawn, to the byte as before.
- The router only reads the spelling (`pg_page_cache_event_code()`). The widget, which has read the event, tells the gate (`pg_page_cache_event_shown()`), so an invented id, an unpublished event, a removed date and a date past the last one leave no copy.
- A single event is drawn (200) whatever `recurrence_number` the address carries. Such an address is not kept: each number would be one more copy.
- Not kept either: another order, a zero in front, a further parameter, another case of the page's name, the bare page. The classic event page: `page-cache-classic-pages.md`.
- `Cache-Control: private, max-age=0`, drawn or from the copy, as a record's address (`page-cache-record-address.md`).

## Whose page is the copy?
- A stranger's. A sign-in, a cart, a currency or a sent form is drawn for that visitor, by the gate's usual rules; staff see their pencil on a page of their own.
- "Back to Calendar" is the one part that belongs to a visit with an anonymous session. A drawn page prints the address from the session; the copy holds the link hidden and empty (`data-pg-calendar-back`, `pg_event_back_taken()`).
- The calendar page leaves its address in the browser's `sessionStorage` (`pg_calendar_back`), and the event page's script gives it to the link, only as a path of this site, also over the session's: a kept calendar (`page-cache-calendar-page.md`) never told the session. Without scripts a copy has no link; nor has an event opened in a new tab.
- A design that prints `__back_url` anywhere but in a link's address (a text, a condition, an attribute) keeps its page out (`personal_calendar_back`).

## When does the copy end?
- When the sale of the date closes ("Bookings close") and one second after the date's end: `pg_page_cache_event_turns_at()`. Offers and every "today" end at midnight as on all pages. There is no moment at which a sale opens.
- A new line of the page that changes by the clock names its moment there.

## What marks it?
- A date that fills or has a place again (`page-cache-customer-posts.md`); every save of the event, its ticket kinds or its calendar; the general job's unpublishing.
- The calendar's Remove and Unremove links work with GET: they call `pg_page_cache_mark_dirty()` themselves. Before, a removed date stayed on kept pages for the lifetime.
- "12 places left" waits for the lifetime, as stock does; the server asks the places again.

## What do its forms do?
- Reserve, ticket kinds and "Tell me when a place frees" are of the kind `cart` (`page-cache-cart-forms.md`). Without scripts, or when the values did not come, `reserve_calendar_event.php` draws the event afresh with the quantities, the address and the kind typed; nothing is reserved until the second press.
- A date that filled or closed meanwhile is refused as before.

Tests: `tests/page_cache_event_test.php`. Related: docs/memory/platform/page-cache-gate.md, docs/memory/ui/calendar-back-address.md
