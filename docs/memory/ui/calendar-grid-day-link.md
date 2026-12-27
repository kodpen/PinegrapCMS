---
name: calendar-grid-day-link
description: The panel's calendar (calendars.php, get_calendar()): a day starts Create Event on that day, how an event's state is said (star, tooltip, pill, line), the filter row's widths and its two phone rows
module: calendar
---

## What does a day of the panel's calendar do?
- Month view: the day number is a link to `add_calendar_event.php?date=YYYY-MM-DD`, plus `&calendar_id=<id>` when one calendar is viewed (the id `get_calendar()` verified against the user's calendars), as the "Create Calendar Event" button carries it. Week view: an icon button (`.pg-icon-button`, plus-circle) in each day card's head. Built by `pg_calendar_day_add_link()`; accessible name and title "Create an event on {date}", the date by `get_absolute_time()` long, in the site's order.
- Drawn only when `pg_calendar_day_add_allowed($user, $minimal)`: a panel user (role below 3, or `manage_calendars`) and not the dashboard's small calendar. A site calendar page (no user) never gets it.
- The form opens 09:00 to 10:00 that day (`calendar-event-shared-form.md`). Before (until step CE1), a day was no link and a new event always opened on today.
- The link is drawn as the grid's number (`.ws-cal-num.pg-cal-day-add`: inherited colour, a tint on hover and focus).

## How is an event's state said?
- In words, one wording for the screen: `Not published` in the filter, the tooltip, the pill and the line. `Not Published` belongs to the comments.
- Month: the chip has one tooltip, "Not published · name · times", also for "Removed" and "Reservations open" / "Reservations closed" (`pg_calendar_occurrence_states()`). The star and the dot keep their hidden text and carry no `title`: before, both tooltips opened one on the other and the event's own left the state out (#22230). One line under the grid explains the star.
- The week's list and the "Close this day" window have room: a quiet pill after the name (`pg_calendar_state_pills_html()`), no star, no dot, no line under the list.
- A visitor sees none of it: a site calendar reads published events only and says reservations its own way (`site-calendar-reservation-words.md`).
- A new event starts unpublished on purpose (`workflow/decisions-made-product-20.md`).

## How is the filter row laid out?
- From 768 px: the date buttons and the filters share a row from xl up (`xl:col-4` / `xl:col-8`), stacked below xl; Calendar, View and Status are `col-auto` at every width, as wide as their values, and wrap when they do not fit. Until #18004 they were shares of the row (5 + 3 + 4 columns), which at a 24 px browser text size cut "Monthly" to "Monthl" and "-All-" to "-Al".
- At a large text size on a phone the month's name or the week's range goes under the stepper (`flex-wrap` on `.pg-toolbar-head`), and the Status value under its label (`flex-wrap` on the input group, `w-auto` on the select). Before, the month pushed the page sideways and the week was broken to one letter a line.
- Below 768 px (issue #13290): two rows with the shared toolbar's classes (`screen-toolbar-phone-rows.md`), no styles of its own. `.pg-toolbar-head`: the stepper and the month's name; in Weekly the week's short range (`pg_list_period_heading($week, null, true)`, "30 Kas – 6 Ara 2026") beside it, or under it where it does not fit, the long dates `d-none md:d-block` above the stepper as before.
- The filter form is `.pg-toolbar-tools`: Calendar, View and Status `col-auto`, as wide as their values, one line scrolling sideways (`gx-0`, `md:justify-content-end`, as `justify-content-end` would push the overflow out of reach).
- Before, the head took four rows, 233 px at 360 px (Weekly 271 px); now 121 px. The panel has no daily view: Monthly and Weekly only.
- The month grid is at least 46.5rem wide and scrolls in its frame (`calendar-month-screen.md`).

Related: docs/memory/ui/calendar-event-shared-form.md, docs/memory/ui/calendar-view-date.md, docs/memory/ui/look-icon-buttons.md
