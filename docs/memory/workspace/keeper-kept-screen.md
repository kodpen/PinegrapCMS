---
name: keeper-kept-screen
description: "Permission" and "Report" on the Site keeper's screen (site_keeper_kept.php): what is allowed and by whom, its history, "Remove the keeper", when the summary goes and who gets it
---

## What does "Permission" show?
- Who allowed it and when, a fold a duty with the facts of the step "Permission" (`ws_keeper_allow_facts_html()`, one function for both), and what the duty does by itself by name (`ws_keeper_kept_acts()`). Read only: a duty is taken away under "Duties", anything else by "Change".

## What does "History" show?
- The newest 20 of the 200 kept changes: who, when, what came and what went (`ws_keeper_history_text()`). A new code of `ws_keeper_plan_difference()` needs its words on both sides; the test goes through them.
- What went is told by its name ("Taken away: Products: Applies"), as the sentence of what came would say the opposite.

## What does "Remove the keeper" do?
- `ws_site_keeper_move($viewer, 'ended', $now)` after a question, also where the keeper is no longer offered: its flows go to the bin and the screen is the empty state. The question promises nothing about how long texts and runs are kept, as nothing deletes or hands them out yet.

## What can be changed under "Report"?
- Daily or weekly, the weekday, the hour (`ws_keeper_report_save()`). The addresses and the channel are the permission's: they are shown as `ws_keeper_report_to()` gives them, so one nobody allowed is not named, and "Change" leads to them.
- "Send a test mail" (`ws_keeper_report_test()`): one mail to those addresses, marked as a test, one in five minutes whoever presses (`ws_site_keeper_test` in `config_text`), a refused one at once again. It leaves no stamp of a matter that was told. Its answer is said on the page, which is not loaded anew (`said` in the action's answer).

Tests: `tests/site_keeper_report_test.php`, `tests/site_keeper_kept_test.php`, `tests/site_keeper_running_test.php`.

Related: docs/memory/workspace/keeper-running-screen.md, docs/memory/workspace/site-keeper-permission-kept.md, docs/memory/workspace/site-keeper-report.md
