---
name: site-keeper-summary
description: The Site keeper's summary by e-mail (site_keeper_summary.php): when it is due, how each figure is counted, what was not done and why, the month against the estimate, the trial week's mail
module: system_status
---

## What is there?
- `ws_keeper_summary_send($keeper, $actor, $trial_until, $now)`: the daily or weekly summary; `ws_keeper_trial_mail()`: the one mail in the last 24 hours of the trial week. The general job calls both (`site-keeper-wakes.md`). `$actor` is `PG_SITE_KEEPER_ID`.
- They answer `sent` and `why`: not_due, no_address, told, failed. Who gets a mail, its foot and its language: `site-keeper-report.md`.

## When is it due?
- At the report's hour, daily or on its weekday, by the site's clock (`ws_keeper_summary_slot()`); an hour the clock skips becomes the next one. Only for a keeper that is set up and allowed; a paused one sends none.
- It counts from the end of the last one, so a pause or a late job leaves no gap. One row of `config_text`, `ws_site_keeper_told`, keeps until when; it is claimed before the mail goes, so two jobs at once send one. Refused by the mail server: the note is taken back and the summary tried an hour later over the same time.
- A trial week that ended with its mail unsent (no job ran on its last day) is said once by the next summary, with the time it ended; the note `trial` marks it, a refused summary does not. `ws_keeper_trial_line()` words it and the mail: while `WS_SITE_KEEPER_ALONE` is false both say every change goes on waiting on a card.
- The first one, the trial week's mail and the month's estimate count from the first permission (`ws_keeper_allowed_since()`, from its history): a changed plan moves `allowed_at`, and with it as the start the runs before the change were told nowhere (PR 22711).

## Where do the figures come from?
- From `ws_assist_jobs` of the keeper's number, by duty (`node_id` is `d_` and the plan's key), never from an assistant's text. "Try" jobs count nowhere.
- Runs: jobs that began in the period (`runs`), so one whose changes wait for a person counts at once; counted at their end, three runs that each made a page read "1 run, 3 waiting", and a duty that only proposes "Did not run". Changes, tokens, the average and what was not done: jobs that ended in it (`ended`). "Waits for you": changes pending now, so one a person accepted is not in it.
- A duty without a run gets its row from `ws_keeper_figures_none()`, never from a list of keys written by hand.
- Refused: `refused` lines of the job's log and web addresses off the list. They are counted in the text of the log; a title that holds the same words has its quotes escaped and is not counted.
- "Not done": the refusals, failures, "A person said no", and why a run stopped (its last `stopped` line, said by `ws_assist_card_stop_reason()`).
- A duty whose runs spend more on average than the figure the person was shown (`tokens_run`) is named with both numbers.
- Architect (2026-12-27): so is one cut at its ceiling on more than half of its runs of the last seven days (`ws_keeper_cut_often()`), a line and no pause: it wants a larger figure or a narrower job.
- The month: tokens since its first second against the plan's tokens a day times the days since it was allowed. No money: the site keeps no price of a token.

- A duty's readings and "Close this duty?": `keeper-duty-worth.md`.

## What did the sandbox show that SQLite did not?
- MySQL's `SUBSTR(text, -4000)` of a shorter text is empty, where SQLite gives the text: the reason of every short log was lost. The end of a log is read from `GREATEST(1, CHAR_LENGTH(log) - 3999)`. (confirmed 1, 2026-12-27)

## What does System Status say?
- The row "Site Keeper" says that a working keeper has no report address, while the Workspace is on. The Workspace is loaded there only on a site that has such a keeper.

Tests: `tests/site_keeper_summary_test.php`.
Related: docs/memory/workspace/site-keeper-report.md, docs/memory/workspace/site-keeper-plan.md
