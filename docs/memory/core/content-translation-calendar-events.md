---
name: content-translation-calendar-events
description: Calendar events in the site translation: the Calendar Events group, which events enter and when they leave, their texts, where they are drawn, which saves open a job
module: translate
---

## Which texts of an event are read?
- Owner type `calendar_event`, group `events` ("Calendar Events") on the Translations screen; code: `includes/translate/calendar_events.php`.
- Name, short and full description, the place; the notes only where a page draws them (the classic event page's notes setting, or `__event_notes` in the widget); the Reserve button's label and the "no places left" message only while the event takes reservations.
- The plain fields are read as text, not HTML: "Kids <12" keeps its "<" and matches the page. `pg_tr_owner_name()` (`screen.php`) writes the owners' names in "Used in:" and the translator's context the same way, a product's by `pg_product_title_text()` (#18241).
- The place is stored as the one line the pages print: `pg_calendar_event_place()` (rooms, then the typed place) builds it for `get_calendar_event()` and for the translation.

## Which events enter?
- Published, in a calendar a translatable page shows, not over.
- Shown (`pg_tr_calendars_shown()`): the `calendar_ids` of a calendar or calendar event widget a page places, directly or through a component (`page_ref`); a widget that names none shows every calendar. The classic calendar pages count by their own calendars.
- Over (`pg_tr_calendar_event_open()`): the end has passed and no repeat is left (`pg_calendar_event_repeat_left()`, removed dates left out). An all day event lasts its last day.

## When do they leave?
- `pg_tr_calendar_events_prune()`, called by `pg_tr_uses_prune()`: when the Translations screen opens and after a whole-site scan. Translations stay in the store.
- With Calendars switched off nothing is read or removed.
- An event that is over still stands in a past month of the calendar. Texts already translated go on being drawn only while another use keeps them (`pg_tr_map()`), so its name returns to the source language.

## Where are they drawn?
- The pass over the finished page finds what stands alone in its element. `get_calendar()` translates the name and short description itself for the site: the widget's month grid prints "19:00 Name" as one text. The panel's calendar keeps the stored words.
- Translated before they are joined: the classic event page's "Location(s): …", the plain-text receipt, My Account's ticket titles. The tickets page never passes the page's translation, so it translates name and place itself.
- The widget's "no places left" message is HTML (`__reservation_message`, `pg_sw_calendar_event_closed_message()`): inline, without its paragraph, so a message of one paragraph finds its stored text (#18319). One of several paragraphs, or beside the product's "out of stock" message, stays in the source language.
- `get_calendar_event()` returns the stored words: the .ics files read it.

## Which saves open a job?
- `pg_tr_owner_auto_saved('calendar_event', …)`: Create and Edit Calendar Event, and the API's event create and update. Never a reservation or a waiting list request.
- Not yet: the Workspace's event changes (`includes/workspace/changes.php`): their texts wait for the next save or a scan. A duplicate starts unpublished and has nothing to translate.

## What stays in the source language?
- The .ics files.

## Why?
- Architect (2026-12-22, #17922): `workflow/decisions-made-product-284.md`.

## Tests?
- `tests/translate_calendar_events_test.php`.

Related: docs/memory/core/content-translation-uses.md, docs/memory/core/content-translation-named-rows.md, docs/memory/ui/calendar-repeat-walk.md
