---
name: workspace-flows-delay-after
description: The Wait box waits until a time after a date ("1 day after the event's end"): the side setting, calendar days over a clock change, the 90 days, a moved event, which campaign profiles it carries
module: campaign_profile_flow, calendar_event_changed
---

## How does a box wait until a time after a date?
- Setting `side` of the `delay` box (`ws_flow_delay_normalize()`): `before` (default; a flow drawn without it keeps its way) or `after`. Read only in until mode, where the amount is the time before or after the date; amount empty or 0 is the date itself on either side.
- On the canvas: "Before or after" (Before the date, After the date), then "This long before it" or "This long after it"; the box reads "1 day after …" with the value's name (Turkish puts the length first, as the card cuts the end). API, MCP and the assistant's drafts: `delay.side` in `ws_flow_setting_values()` and the hint in `flow_draft.php`.

## Which moment is it?
- `ws_flow_delay_side_moment()`: the date plus the length, then on to the time of day (`ws_flow_delay_at_time()`). A day after is a calendar day in the site's zone: 1 day after 28 March 18:00 is 29 March 18:00 when the clocks change that night. Minutes and hours are exact.
- Days before a date, and days of a plain wait, stay 1,440 minutes each: running flows keep their moments.
- A moment already past follows "If the moment has passed"; an empty date or one that is no date fails the box, as before a date.

## How long at most?
- 90 days (`WS_FLOW_DELAY_MAX`) for the length, and for the whole wait from now. After a date, those 90 days are calendar days moved on to the time of day too (`ws_flow_delay_far()`), or 90 days after an event that has just ended would fail for an hour of the clock change or for its time of day.

## What if the calendar event changes while a run waits after it?
- `pg_calendar_event_flow_wait_moved()`: a longer, shorter or moved event moves the wait with it. When the new moment has passed the wait ends at once, as a waiting campaign goes at once; a wait before or at the event is left alone once the event itself has passed.
- A cancelled event, a date taken out of a series or a place given back: the run goes on, and its e-mail and SMS boxes write to nobody (`ws_flow_reservation_over_line()`).

## Which campaign profiles become flows by it?
- "N after the start" and "N after the end" of a calendar event, with or without a send time: [[campaign-profile-flow-map]]. "Before the end" is refused.
- A site whose profiles were switched before (#20558) keeps those it left: the switch runs once. Its stored report still holds the reason "It waits a time after the calendar event's start, which no Wait box counts from.", so that key stays in the language files.

Tests: `tests/workspace_flow_delay_after_test.php`, `tests/calendar_event_changed_test.php`, `tests/campaign_profile_flow_test.php`.
