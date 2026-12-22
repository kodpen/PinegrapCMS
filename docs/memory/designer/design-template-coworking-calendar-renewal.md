---
name: design-template-coworking-calendar-renewal
description: Coworking: the event calendar with a page per date and sample events, the Open Membership renewed monthly as a subscription, My Subscriptions on My Account, features
---

## What does the event calendar add?
- `event_calendar` ("Event Calendar", public) places `event_calendar_view`: `calendar_view`, every calendar of the site (`calendar_ids` empty), the upcoming view, 12 dates, each opening `calendar_event`. Beside it a "Found a date?" card with three steps, Sign Up for an Event and Community Events.
- `calendar_event` ("Calendar Event", not in the sitemap) places `event_calendar_event` (`calendar_event_view`) and a "Coming along?" band that links `event_signup` and back to the calendar.
- Both widgets use the editor's starter layouts (`'tree' => 'starter'`). Motion from node interactions (`_fx`): the calendar and the band fade in on view, the steps rise one after another.
- Links: the Community Events page's toolbar, the footer's The Space column and My Account's Events card.

## Why two kinds of event?
- The Community Events list and its sign-ups stay records of the Events collection form. The calendar shows the site's Calendars events, which the staff add under Calendars.
- Publish makes the Community Calendar with four sample events (`events` key, [[design-template-events-key]]). An event that is on both pages takes its day from `$event_in_days` (`events.php`), so both show one date; the day is past a weekend.

## What is the monthly membership?
- `CW-OPEN-MONTHLY` "Open Membership, Renewed Monthly" in the Memberships group: the Open Membership's prices and points, `membership_days` 31 (a long month leaves no gap between charges), not shipped, `'recurring' => array('period' => 'Monthly')`.
- The catalog's `recurring` key is read by `_pg_tpl_recurring_columns()` (`includes/fn/designer.php`, from the gym's step #13484).
- Buy a Membership's How It Works gets a "Rather not buy every month?" box (search section `cw-monthly-renewal`); its header names the renewing plan.
- My Account shows "My Subscriptions" and the `subscriptions` section (pause, resume, cancel) under `has_subscriptions`, as the gym's.

## Which features does Publish switch on?
- `features`: `calendars`, `commerce`, `forms`, `maps`, `tickets`.

## Which tests cover it?
- `test_coworking_events_calendar` (`design_template_coworking_events_test.php`), the subscription lines of `test_coworking_members_catalog`, and the page lists of the events and main tests; `test_coworking_calendar_gives_an_event_its_own_day` for the dates.
