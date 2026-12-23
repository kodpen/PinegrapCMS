---
name: site-left-alone-hunt
description: Bug hunt of the owner's return after half a year without a sign-in (#19088): figures whose link shows less than they count, daily figures that stopped and did not say so, what read clean, what was left
---

## What was walked?
- A sandbox with half a year of rows (orders, submissions, comments, visits, notifications, refused mail, withdrawn connections, rates 120 days old, offers that began and ended, a general job silent for a month) and its first hour: sign-in, password reset request, both dashboards, System Status, the bell, the lists behind them, one run of the general job.

## What was fixed?
- "Since your last sign-in": the visits chip counted from June and opened the last 30 days, the blocks chip the firewall log's 7. Both open the span now, the log at most its 30 days (`pg_dashboard_v2_chip_url()`).
- Exchange rates card: "Updated every day" stood over rates of August. It says since when they are not updated, or that no daily rate is recorded (`pg_dashboard_v2_fx_note()`); a rate carried from before the seven days no longer reads "no change".
- Communication › Sends: "Failed 93" over an empty list, as the list opens on 7 days and a failed message is kept a month. The Failed and Outcome unknown figures open their messages.
- Stock Planning: with the nightly job stopped the days left, order-by days and the quantities of New purchase order stayed as on the last night. A warning names that day (`erp_stock_plan_stopped_on()`).
- Tests: `tests/site_left_alone_test.php`.

## What is the rule behind them?
- A figure's link opens the span the figure counted, and a figure a scheduled job works out says of which day it is once the job has stopped.

## What read clean?
- System Status: backup age, stopped jobs, an update check over a week old, CA bundle; its Alerts chip keeps 7 days.
- Offers list and card (expired, days left), Currencies and Subscriptions lists, Connections' "Needs attention" block, the orders chip, Next up's links, the Search Console and Customers cards (they name their day).
- The bell: every row dated, one update row however many versions wait. Release Notes: every version, the newest open.
- The general job after a month: one alert, no old mail sent again; failed messages older than a month are swept (decided).

## What was left?
- Issues: a stopped connected account is told nowhere (#19153); older orders not shipped and submissions not answered are counted nowhere (#19154), both need a decision; ended sessions in "Sign-in and devices" (#19155); a bell title at 0 flows (#19156); old alerts that say "2 months ago" (#19164).
- Not tried: two-step sign-in, a real mail server, provider or AI key without credit, a real update over several versions (`release/upgrade-runner-hunt.md`), expired cards (`subscriber-card-expires-hunt.md`).

Related: docs/memory/platform/outage-catch-up-hunt.md, docs/memory/platform/updated-while-open-hunt.md
