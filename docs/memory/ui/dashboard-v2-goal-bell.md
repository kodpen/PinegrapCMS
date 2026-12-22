---
name: dashboard-v2-goal-bell
description: My goals' bell line "goal_reached": once a span, the told mark the server alone keeps, the second guard on the person's bell lines (#17211), what the line keeps, how a device banner names the site
---

## When does the bell tell a reached goal?
- When the card is read and a goal is at or past its target (`pg_dashboard_v2_goal_told_due()`): one bell line `goal_reached` addressed to the person (`pg_dashboard_v2_goal_bell()`), then the span's start is kept on the goal as `told` in the layout JSON (`pg_dashboard_v2_goals_told_write()`, read again before the write and marked only where the goal is still the same). Two cards read at once are held to one line by the rate guard `goal-bell` (one hour).

## Who holds the told mark?
- The server alone. `pg_dashboard_v2_personal_save()` drops any `told` the card sent and gives each saved goal the stored mark of a goal with the same metric, target, span and "Only for", the same name first, each mark once (`pg_dashboard_v2_goals_keep_told()`, `includes/dashboard/v2/personal.php`).
- Why (#17211): the mark was taken from what the card sent, so a dashboard opened before the goal was reached (another tab, another device) that saved its goals afterwards wrote them without it, and the bell told the same span again, once an hour. The owner got "You reached your goal" three or four times in one morning.
- So `told` survives a move, a delete of another goal, a save from a stale copy and an edit that keeps metric, target, span and "Only for" (a rename too); any other edit drops it, so the changed goal may be told again in the same span.
- The card is still sent the goals with the mark written on that read (`pg_dashboard_v2_goals_sent()`).

## What if the mark is lost anyway?
- Before a line is written, the card reads the person's `goal_reached` lines with the goal's name, span and target written since the span's start (`pg_dashboard_v2_goal_told_before()`, query `pg_dashboard_v2_goal_told_query()`). One found: no line, only the mark is written again.
- A line the person deleted from the bell no longer counts.

## What does the line keep?
- The name in `title`, the figure in `order_total`, the target in `product_id`, the span key in `form_id`; the bell writes "Goal reached: {name}" over "{figure} of {target} · This month" (the span's own name once it has ended: `goal-bell-period.md`) and opens `welcome.php`; module System, glyph `bi-bullseye`.
- The device push banner keeps the sentence `You reached your goal "{name}".` (`ui/bell-titles.md`).

## Does the push banner say which site?
- Read from the code, not seen on a device: a panel push is a web push shown by the site's own service worker (`sw.js`), so the browser names its sender. Desktop Chrome and Android Chrome show the site's address under the title; an installed panel app shows its name, the site's title (`manifest.php`, `PG_APP_NAME`). The native team app's push carries only a badge, no banner text (`api/api-native-push.md`).
- So several sites with a goal of the same name each send their own banner, told apart by that sender line; the sentence itself was not changed (#17211).

Tests: `tests/dashboard_v2_personal_test.php` (`test_dashboard_v2_goal_told`, `test_dashboard_v2_goals_keep_told`, `test_dashboard_v2_goal_told_query`).

Related: docs/memory/ui/dashboard-v2-goal-drawer.md, docs/memory/ui/bell-titles.md
