---
name: design-template-events-key
description: A template's `events` key (TF1): a sample calendar and events dated from the day of publishing, made by Publish only while the site has no upcoming calendar event
module: design_template_events
---

## What does a template's `events` key hold?
- `'events' => array('calendar' => lang('Events'), 'items' => array(array('name' => lang('Open day'), 'day' => 7, 'start' => '18:00', 'minutes' => 120, 'description' => lang('…')), …))` in `includes/design_templates/<id>.php`.
- `day`: calendar days after the day of publishing, 0 to 365. `start`: local time `HH:MM`. `minutes`: 15 to 1440. `description`: optional, at most 255 characters, written as the short description and as one paragraph of the full one.
- A template with the key lists `calendars` in `features`, so the Features set-up switches Calendars on first (`tests/design_template_events_key_test.php`).
- Shipped in Bakery, Bookshop, Craft Brewery, Café ([[design-template-cafe-calendar]]), Charity, City Hall, Coworking, Events and Conferences ([[design-template-events-map-news]]), Art Gallery, Public Library, Marina, Museum, Music Artist, Planetarium, Restaurant, Private School, Sports Club, Theatre and Zoo and Aquarium; the other calendar templates get it in the TF2 to TF15 steps of `plans/template-second-round.md`.

## When does Publish make them?
- One set-up of `pg_design_template_publish_setups()` ('events', after 'booking'); the Publish sheet lists the calendar with the number of events, then each event with its date and time, under the note "Sample events for the calendar page, dated from today: …". A site installed with a template gets them too (`includes/install_design_template.php` runs the set-ups).
- Only while the site has no calendar event still to come: none ending now or later and none repeating (`pg_design_template_events_due()`). A second Publish does nothing while the samples are ahead.
- Why not "only where the site has no calendar": both starter sites (`data/backups/*_default/sql.sql`) ship seven calendars, so that test would never pass. The English starter has no event, the Turkish one two from 2019.
- The calendar of the key's name is taken when it exists, else made (`pg_calendar_save()`); the events are published, without repeats or reservations, and are the operator's to change or delete in Calendars. One Site Log line names them.
- Dates are counted with `pg_calendar_days_later()` and kept in the site's local time like the event screens (`commerce/recurring-calendar-days.md`).

## Which test covers it?
- `tests/design_template_events_key_test.php`: shipped keys have the shape and switch Calendars on, refused shapes, date order, the dates from a fixed day (past midnight and the year), the sheet's items and note. `tests/design_template_booking_test.php` checks the set-up order.

Related: docs/memory/designer/design-template-booking.md, docs/memory/designer/design-template-refresh-rules.md, docs/memory/designer/design-template-features.md
