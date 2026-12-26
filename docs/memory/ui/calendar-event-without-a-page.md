---
name: calendar-event-without-a-page
description: A calendar on the site with no page for a single event: the event's name is text on every calendar, and Edit Calendar Event says how to give it a page and that nobody can reserve until then (#21529)
module: calendar_pages, widgets_lists_calendar
---

## What does a visitor see when no page opens an event?
- The event's name as text. The Calendar View widget (its event rows, Day with times, the lists built from Days of the calendar and Events of the day), its month grid and the classic calendar page all agree; the RSS feed's item links to the calendar page.
- Symptom it fixed (#21529): the rows printed the name as a link to `#`, and "Add to my calendar" as a link with an empty address, which opened the page again. A tap did nothing.
- Both addresses are empty for the whole widget or for none of it, so the row template is changed once, before the rows are filled: `pg_sw_calendar_event_addresses()` names the two tokens, `pg_sw_lists_unlink()` makes the text.

## What does the unlinking do to a design?
- `<a>` becomes `<span>` with its classes and content. A link drawn as a button stays, switched off (`disabled`, `aria-disabled`). `list-group-item-action` and `stretched-link` go: they light up or cover a card.
- HTML of the site's own (`{{__event_url}}` or `^^__event_url^^` in a Custom HTML block, words around it too) is treated alike. A tag that is no whole link, such as an `<a>` never closed or an `<area>`, loses its `href` alone.
- The token itself is empty now, so a condition "Event detail URL is not empty" hides its element; with `#` it never did.
- The same function draws a set's part that is switched off on the product page.

## What does Edit Calendar Event say?
- Under "Address on the site": which page shows the event, that it opens no page of its own, and how to get one (`pg_calendar_event_page_how()`). For a page with the Calendar View widget: the Calendar Event widget on a page, or the Calendar Event View page type; the widget finds it.
- A classic calendar page links only the page chosen under Calendar Event View in its own settings, so its text says that too.
- An event with "Accept Reservations" on adds "Visitors cannot reserve a place until then.": the Reserve button is on the event's page alone.

Tests: `tests/calendar_pages_test.php`, `tests/widget_lists_calendar_test.php`, `tests/widget_lists_product_test.php`.

Related: docs/memory/ui/calendar-shown-on-pages.md, docs/memory/designer/widget-lists-calendar.md, docs/memory/designer/calendar-day-with-times.md
