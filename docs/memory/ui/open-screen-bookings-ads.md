---
name: open-screen-bookings-ads
description: How the booking, calendar, event, event location, ad, ad region and auto dialog screens show what the assistant changed, and what their saves take from the stored record (#21728)
module: form_opened_values, assistant_panel
---

## What do these screens do after a change by the assistant?
- The lists draw the changed rows again. Bookings as a day or a week, and View Calendars, are exchanged whole (`data-pg-records="kind" data-pg-records-view="name"`; nothing may be typed in such a part). View Calendars keeps its view in the session, so the part's name holds a digest of it: when another tab chose another month, nothing is drawn.
- The edit screens take the new values while clean, else they show "This record has changed." with "Reload". Edit Event shows that line too when a ticket kind came or went (another number of rows). "Move or hand over" always shows it: its free times are of before.
- Someone who may no longer open the record sees the line and no value: the page read again is the screen itself, behind its own gate. Tried 2026-12-26 with a User account on an event, a booking and an ad moved out of reach; the save is refused as well.

## What does a save leave alone?
- Before #21728 the saves of Edit Event, Calendar, Event Location, Ad, Ad Region and Auto Dialog wrote every field as the form showed it. A name typed in an open form moved an event back to its old time and room, put an ad back into its old region and switched a pop-up on again.
- Now a field nobody changed takes what is stored now, before the checks run (`pg_form_opened_post()`): the room is checked for the time the event has, and an ad in a region out of the person's reach is refused.
- Written together, once one of them was changed: an event's all day, start and end; its repeat; its ticket kinds; the closing time; a region's autoplay and interval; when a pop-up opens; what it shows.
- A calendar or a location made since the form was opened is not an unticked box: what is stored stays.
- After a refused save the form starts from what it took, so a second change is kept as well.

## How is an event compared?
- `pg_calendar_event_form_compared()`: the box of an all day event posts the day alone, the stored value has a time; the repeat select posts its first choice for an event that does not repeat; the kinds of tickets are one value.
- "Publish to Calendar Pages" and Remaining Spots keep their own rules (`published_was`, `number_of_remaining_spots_was`).
- An event that becomes all day while its form is open: the form takes the time first, then the switch makes it a day (`pgRecordOwn` in `edit_calendar_event.php`), else the next save refused the date.

## Which shared parts came with it?
- "Last Modified": `pg_record_saved_html()`. A save that reads a liveform: `$_REQUEST = pg_form_opened_post($_POST, …) + array_diff_key($_REQUEST, $_POST);` before `add_fields_to_session()`; with `+ $_REQUEST` alone a switch turned off meanwhile came back on.

## Why is a rich text compared as 'html'?
- The editor posts a text nobody touched with its own line breaks, entities, closed tags and order of attributes (seen in the browser, 2026-12-26), so as plain text it always counted as changed. The kind 'html' reads those as the same. It only decides when the stored text moved meanwhile; else what was posted is written. A space alone taken out between two words counts as no change then.

## What does Edit Booking do?
- Its save never writes the time, the staff member or the room: they belong to "Move or hand over". A form drawn before the booking last changed is refused as before, and what was typed in it is lost (`updated_at_was`, the field `updated_at` until #21728).

## What was mended of #21609?
- A list told of a change that changed nothing in a row said "1 row updated": `rowSays()` counted the "Details" cell, which a row just drawn does not have yet.

Tests: `open_screens_bookings_ads_test.php`. Related: docs/memory/ui/open-screen-join.md, docs/memory/core/form-left-open-hunt.md
