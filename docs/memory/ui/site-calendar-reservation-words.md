---
name: site-calendar-reservation-words
description: The site's calendar page says in words whether an event takes reservations: the hidden text beside the dot, the filled and the hollow dot, the line under the calendar
module: calendar
---

## How does a visitor learn whether an event takes reservations?
- On every view of the classic calendar page (`get_calendar()` without a user): a dot before the event's name, `pg_calendar_availability_icon()`. Open is a filled green dot, closed a hollow grey one, so the shape tells them apart without the colour.
- Beside the dot stands "Reservations open: " / "Reservations closed: " as hidden text; the dot itself is `aria-hidden`.
- One line under the calendar (`pg_calendar_availability_legend()`) explains the dots, and names only the kinds that view draws; a calendar without reservations has no line.
- Before (issue #22243) the state was a green or light grey dot alone: a screen reader read "black circle", and the light grey was hard to see on white.

## Why are the styles inline?
- A site's theme need not carry Bootstrap, so `visually-hidden` may not exist there. The hidden text sits in a `position: relative` span, or it would widen the page from inside a calendar that scrolls sideways.
- The panel's calendar has its own classes and words: `calendar-grid-day-link.md`.

## Why does the dot say `position: static`?
- The dot is a span inside a span. The starter design moves the spans of its upcoming events by 26 pixels (`.calendar_7 span`), so the dot moved twice and lay over the first letters of every event (#23281). The inline value holds the dot in the pair, on running sites too, whose own theme keeps the rule.

Related: docs/memory/ui/calendar-grid-day-link.md, docs/memory/commerce/calendar-reserve-occurrence.md
