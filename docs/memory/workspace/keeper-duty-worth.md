---
name: keeper-duty-worth
description: What a duty of the Site keeper is worth (site_keeper_worth.php): the figures of the summary, when a duty brought nothing for four weeks, "Close this duty?" in the mail and on the screen
---

## What is a duty's worth?
- What it did for the site, counted from the site's own records, never from an assistant's words. A "Try" run counts nowhere.
- Tokens and changes stand in the summary's own line (`site-keeper-summary.md`). "Readings of the records it made" (`ws_keeper_worth_readings()`): people's readings of the newest 500 records the duties created (`ws_ai_changes` record_new/create/applied with `submitted_form_view_stats`). That table counts by day, so a summary takes the days that are over: each day stands in one mail. A duty's row on the screen says the same for its seven days, today included.

## Which figures have no source?
- Readings of a page it made: the hourly page counters include crawlers. What a watch caught: no row says a finding was a duty's. Orders it moved on: no area lets a duty change an order. They are left out, not guessed.

## When did a duty bring nothing?
- `ws_keeper_brought_nothing()`, pure: in 28 days it ran, no change of it stands (`applied`) or waits (`pending`), and nobody read a record it made. Undone, refused and failed changes are nothing.
- Quiet by nature, never asked: a duty whose areas only read, or that besides reading only hands work over in the Workspace. A watch that found nothing did its work.
- Never asked either: a duty with an area that leaves no row of a change (`kinds` empty in `ws_assist_area_rows()`, as pictures); one paused; one that cannot be done; none of a paused keeper.
- Too young: 28 days count from the last time its present words or rights were allowed, and not before the end of the trial week (`ws_keeper_duty_since()`).
- Too rare: its quickest wake comes more seldom than every 28 days. Its first run has to lie within one rhythm of the window's start, else the keeper was paused for a part of it. A duty woken by an event alone has to have run in the first 14 days.

## How is "Close this duty?" asked?
- In the summary: a sentence with its tokens of four weeks and a link to the keeper's screen. A daily summary asks on the report's weekday, so once a week. A duty that did not run in the summary's time is not asked about there (its worth goes into the rows of `ws_keeper_figures()`, `ws_keeper_worth_into()` adds none); the screen names it. The mail does nothing itself; the trial week's mail does not ask.
- On the screen: a card above the band (`ws_keeper_worth_around()`), absent while there is no such duty. Its button is the act of "Remove" (`ws_site_keeper_duty_remove`, `ws_keeper_narrow()`): asked first, no new permission, a line "narrowed" in the history. The card and the screen stand in one `[data-ws-keeper-running]`, as the script takes the first one of the page.
- The duty's flow goes to the bin and its scheduled rows are cancelled. A start already in `ws_scheduled_queue` stays `waiting` until it is due and is dropped then; it never runs. (confirmed 1, 2026-12-28)

## What does it cost?
- Nothing without a keeper. No row of a run is read while no duty could be one by its age, kind and rhythm. With 100,000 jobs and 100,000 changes on a sandbox: 145 ms for the question, 6 ms for the readings. (confirmed 1, 2026-12-28)

Tests: `tests/site_keeper_worth_test.php`.
Related: docs/memory/workspace/site-keeper-summary.md, docs/memory/workspace/keeper-running-screen.md, docs/memory/workspace/site-keeper-permission-kept.md
