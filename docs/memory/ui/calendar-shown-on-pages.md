---
name: calendar-shown-on-pages
description: Calendars, Edit Calendar and Edit Calendar Event name the page of the site that shows a calendar or an event, or say "No page shows this yet." (#20953)
module: calendar_pages
---

## Which page of the site shows a calendar or an event?
- Three panel screens say it (#21177): Calendars (column "Appears on these pages", three pages and "and N more"), Edit Calendar (a Summary row, every page), Edit Calendar Event ("Address on the site" in the status column). When no page does they say "No page shows this yet." and how to put the calendar on one.
- Symptom it fixed: on a site without a calendar page an event with reservations open looked live in the panel, and no visitor could reach it.

## What counts as shown?
- What a visitor is served: a classic Calendar View page or a page with the Calendar View widget (a widget that names no calendar shows all), outside the Recycle Bin, the drafts and archived folders, while Calendars is on. The sitemap and noindex switches do not matter.
- The event's address is the one the calendar links to and the sitemap lists: `?id=`, with `recurrence_number` when its first date was removed. A page open to everyone is taken before a private one; the access type stands after a page that is not public.
- Said instead of a link: not published; every date removed. Said beside it: no calendar page leads to the address; the calendar page opens no event page, with how to give the event one ([[calendar-event-without-a-page]]).
- A page the signed-in user may not open is printed as "A page you may not open", without name or link (`pg_calendar_page_link_html()`).

## What does it cost?
- `pg_calendar_view_pages()` reads the pages once for every calendar: with 100 calendars and one designed calendar page Calendars went from 40 queries to 52, Edit Calendar from 41 to 53, Edit Calendar Event from 63 to 80 (measured 2026-12-26); no query is made a calendar.

## Why do the reservation fields carry aria-required and not required?
- Reserve Button Label, Reservation Product and Next Page are hidden while "Accept Reservations" is off, and a hidden `required` box holds back Save. `aria-required="true"` (liveform attribute; `aria_required` option of `pg_picker_field_markup()`) draws the same mark through `pgInjectAriaAndRequiredMarkers()`, and the server refuses an empty one.

Test: `tests/calendar_pages_test.php`.

Related: docs/memory/visitors/sitemap-designed-calendar-events.md, docs/memory/ui/calendar-event-shared-form.md, docs/memory/ui/required-boxes-and-seo-counter.md
