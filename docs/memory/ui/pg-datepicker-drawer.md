---
name: pg-datepicker-drawer
description: The date calendar in a panel drawer: drawn after the field in a hidden .pg-date-inline wrapper, opened on focus, click or ArrowDown, with the popup's surface inside its column
---

## Where does a drawer's calendar go?
- `pg_fields.js` `inlineIn()` passes `inline: true` to `pgDateTime.attach()` for a field inside a `.drawer` (File Manager access drawer ACL expiry rows, API application drawer Security tab `d_expires`).
- A field marked `data-pg-calendar-inline` gets the same anywhere: for a dialog too short to hold the 410 px popup above or below the field (Bundle settings' Publish time on a phone, #9998). The dialog grows with the calendar.
- `attach()` puts a `.pg-date-inline` wrapper after the field and draws the calendar (`inputMode: false`) on a `<div>` in it: the library takes over its element's classes. It stays in the drawer's flow; a popup would hang off the drawer's scrolling body.

## When is it shown?
- `onDemand()` in `pg_datetime.js`: the wrapper starts `hidden`; focus, a click or ArrowDown (Alt+ArrowDown too) on the field show it, as a popup opens elsewhere.
- Hidden again by a date pick (date mode) and Done (with a time row), both with focus back on the field without opening it again; Escape on the field or in the calendar (`preventDefault` + `stopPropagation`, so the drawer stays open); focus leaving to an element outside field and calendar.
- A focus loss to nothing (`relatedTarget` null) right after a press inside the calendar keeps it open: Safari does not focus a clicked button and the library redraws the days under the pointer. Any other loss to nothing hides it.

## How is it drawn?
- `pg_datetime.css` (`@layer custom`, which comes after Bootstrap's `components` layer that strips a non-input calendar's border and shadow): the popup's surface (`--pg-bg-body`, `--pg-border-color-translucent` border, `--pg-radius-lg`, `--pg-shadow`), `width: fit-content`, `max-width: 100%`, `overflow-x: auto`, `.5rem` padding and 1.5rem day cells, so a month fits a half-width drawer column; a narrower one scrolls it sideways, never over the next column.
- `.pg-date-inline[hidden]` takes no room.
- The Bookings staff drawer's days off table has columns narrower than a month, which hid Saturday and the next month's arrow behind a sideways swipe: below 576 px the cell whose calendar is open takes the row, from 576 px the month runs over the empty part of the next columns (`.pg-booking-hours` in `backend.src.css`).
- Below 576 px a pair of days does the same: the day whose calendar is open takes the row in the plan drawers (`.ws-plan-pair`) and in a settings drawer's `.row > .col-6`. Before, half a phone hid Sunday (#24035).
- In a grid row the wrapper is a grid item: the row places it (the plan drawer's roadmap step spans it over the row, `workspace/workspace-plan-drawer-phone.md`). The hidden posted input keeps 1 px by `.pg-field-native.pg-field-native`, which beats `.pg-input` (#9858).

## What did the fix change?
- Before #3271 the calendar was drawn open for good as soon as the drawer tab showed, with no surface, wider than its `col-6`, over the next field's help text (API application drawer, Security tab).
- Tests: `tests/pg_datetime_drawer_test.php` (Node run of `pg_datetime.js` against a fake document, and the CSS rule); `tests/pg_fields_test.php` `dp_drawer` keeps the wrapper and `inputMode: false`.
