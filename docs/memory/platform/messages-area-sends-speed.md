---
name: messages-area-sends-speed
description: How fast Communication › Sends reads 500,000 rows a queue (MA2 #9252, MA2b #9275): the architect's 300 ms, keyset bounds per branch, measured batches, the slow search and heading sorts left open
module: messages_sends
---

## What must a batch take?
- Architect (2026-11-13, #9081): MA2 measures a batch with 500,000 rows per queue inside the period; over 300 ms the keyset bound goes into each branch (a list table driver change) before the tab opens to everyone.
- The period is set inside every branch on its indexed time, so a batch never reads outside it ([[messages-area-sends]]); manual e-mail campaigns are the exception, below.

## What was measured?
- MA2 (#9252) read the union whole: 5.5 s per first batch with 500,000 rows per queue in 7 days (MariaDB 10.11).
- MA2b (#9275) moved the work into the branches: the source gives `branches` and `branch_id` (`rid`, the row's own id), and the driver bounds, orders, limits and counts inside each one (`ui/list-table-driver.md`).
- Same data after MA2b: first batch 132 ms (count 1,000,000 included), next batch 14 ms; 24 hours 24 ms; any channel, state or source under 250 ms.

## Which day is a manual e-mail campaign listed under?
- The day it goes out (`pg_messages_sends_campaign_at_sql()`): `start_time`, the site's clock, else the day it was made; never before that day. By the day made alone, one made nine days ago and sent today was missing under 7 days (#18831).
- A planned one is listed while it waits, on top. One finished by Send now ahead of its send time is dated the day it was made, as Send now stores no time.
- The branch reads every manual campaign by `email_campaign_profile_id = 0`, not by `start_time`: about 20 ms a batch with 5,000 of them beside 100,000 automatic messages.

## Which day is an automatic campaign's message listed under?
- The day it goes out, by the same rule: `start_time` when that is after the day it was made (a profile's delay, a gift card for a later day), else the day it was made. By the day made alone, a message with a 14-day delay was missing under 7 days on the day it went out (#18850).
- Two reads, as one `OR` over both columns leaves the index on a long period: one without a delay by `created_timestamp`, one with a delay by `start_time` (`KEY start_time`). The second read's condition is the first one's negated, so a row is in exactly one.
- Each names its index (`FORCE INDEX`): for 90 days the server chose the whole table, message bodies included.
- First batch with its count, 100,000 automatic (one in four delayed) and 5,000 manual rows over a year, 2 KB bodies: 7 days 35 ms, 30 days 65 ms on MariaDB 10.11 (MySQL 8.0: 52, 116). 90 days: 135 ms (MySQL 285) with the table in memory, 313 to 495 on MariaDB with the default 128 MB buffer pool, where one read took 715.
- 100,000 automatic messages inside one period take 1 to 3.4 s (one read: 0.05 to 0.8 s): the delayed read sorts all its rows by a computed time. The way out without a schema change: the list table driver lets a branch name its indexed order column.

## What is still open?
- Search at that volume: 3.2 s, a LIKE scans every row (the old queue screen took 1.3 s on 500,000).
- A heading sort other than Date or Channel: about 2 s, a branch sorts its whole period.
- Not changed by MA2b: a question for the architect once a site meets it; an index or column for it is a schema question for the owner.
