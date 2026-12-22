---
name: calendars-merge-census-2
description: MC4 census (2026-12-22), part 2: what the calendars build twice (repeat rules, .ics text, month grids), who else draws one, the shared parts proposed, what needs the owner
---

## How many places work a repeating date out?
- 16. The site's rule is walked in 6 PHP places, about 760 lines: `get_calendar()`, `check_calendar_event_location_availability()`, the RSS feed in `get_page.php`, `check_for_recurring_instance_in_the_future()` (`ecommerce.php`), `pg_calendar_event_recurrence_dates()` (event form) and `pg_calendar_occurrence_date()`. The first four are one block copied, about 570 lines.
- The Workspace has 7: task series (`ws_recurrence_nth()`, `_next()`) and their JavaScript twin, plans (`ws_personal_plan_repeat_day()`), flows (`ws_scheduled_next_run()`), yearly plan items (`ws_event_in_year()`), and two iCal readers (own calendars, holidays).
- Three more: ERP (`erp_expense_recurring_step()`), subscriptions (`pg_subscription_next_charge_at()`), content review (`pg_content_review_next_date()`).
- They agree where run side by side: the site's two pure functions (84,000 dates), task series and plans (76,800), ERP's month step.
- The cost: an occurrence's end was corrected elsewhere, not in the cart's copy (bug #17656).

## What else is built twice?
- .ics: three writers (site event, booking, subscription) over two pairs of escape and fold functions (`pg_booking_ics_*`, `ws_ics_*`). Only the Workspace's cleans control characters and broken UTF-8.
- The whole weeks of a month: four PHP loops (Work Calendar, My calendar, Sends, Data tables) and one in the task page's script.
- Look: `.ws-cal-*` is drawn by four screens; the panel's site calendar has its own table (`.monthly_calendar`).

## What differs, and is there a reason?
- With one: the stores (public and sold; the team's; private), who may see, rooms and reservations, floating times in the site's .ics.
- With none: the week's first day (the panel's language on the site's side, always Monday in the Workspace); an event over several days, drawn on every day in the Workspace and the calendar widget, on its first day only in the panel, the classic page and the dashboard card (open since #14663); the grid's look and its phone form.

## Who else draws a calendar?
- Sends › Calendar and a Data table's Calendar view: the Work Calendar's classes, own PHP grids.
- Bookings (`view_bookings.php`): own day cards, the panel's week start. Staff hours: a weekday form.
- The dashboard's Calendars card (five weeks) and the site's calendar widget (month): own grids over `get_calendar()`'s rows.
- Date fields and the booking widget: the vanilla-calendar library (`pg_datetime.js`). The task page's day picker and the Planning Board's week draw their own.

## What is proposed?
- Share the rules and the grid; stores, forms, rights and sync stay apart.
1. One walk of the site's rule: `pg_calendar_event_recurrence_dates()` moves to `fn/calendar.php` and the four copies call it. It wins: pure, tested, stops at a day. One step; with `pg_calendar_occurrence_window()` it closes #17656.
2. One "k-th date" function for task series, plans and ERP; the script twin stays. Small.
3. One escape and fold pair in `includes/fn/`, cleaning as the Workspace's. Small.
4. One "weeks of a month" function taking the first day. Small.
5. One server-drawn grid for Sends and Data tables. One step.
6. The panel's site calendar on that grid: whole weeks, chips, "+N more", the phone form. The Workspace's look wins: it reads on a phone. Several steps.
- 1 to 5 change nothing a person sees but #17656's fault. No schema change in any.

## What needs the owner's word?
- Piece 6, the panel's new Calendars look.
- An event over several days on each of its days in the panel, the classic page and the card. Small.
- The Workspace's week starting on the language's first day. Small.
- A gap, not a merge: the site's events as a read-only layer on the Work Calendar and My calendar, for who may open that calendar. One step.

Related: docs/memory/workspace/calendars-merge-census.md
