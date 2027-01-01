---
name: site-keeper-step-room
description: Site keeper: a step begins only where the tokens left cover the dearest of its kind, room stays for one article's check, new articles are checked one after another (site_keeper_step_room.php)
---

## Why did runs pass their ceiling and publish nothing?
- The ceiling was asked before a turn, and a turn that crossed it was finished. With long news and three or six articles two runs spent about 200,000 tokens on writing and ended over 300,000 with no article checked twice (test side, 2026-12-31). Nothing was published.
- The ceiling was not raised. What is left is asked before a step begins.

## When does a step begin?
- Architect (2027-01-01): only where what is left covers the dearest step of its own kind in this run. Writing and the second check are judged apart, as a question costs far less than a turn that writes.
- Writing: `ws_keeper_step_cost()` keeps the dearest turn in the job's config (`step_most`), `ws_keeper_write_stop()` asks before each turn (`ws_assist_turn_ends()`). A turn of the research counts for neither; it has limits of its own (`site-keeper-research-pass.md`).
- The check: `ws_keeper_check_most()` reads the dearest question from the job's requests, without the second try and the question about one source's news. `ws_keeper_check_stop()` holds only a change that still waits for that check. One the check passed is written at once, past the ceiling too, as a write costs no tokens.
- The first step of a kind has no figure, and none is estimated. Before the first turn that writes the room for the check is asked for all the same; the ceiling alone holds the first question.

## What room stays for the check?
- Before every turn that writes, the first too, room for both questions about one article stays: twice the run's own dearest question, or `WS_KEEPER_CHECK_ROOM` while it has none. The figure stands in that constant alone, with its measure beside it: it stays above the most both questions were seen to cost, and a longer question is measured anew.
- Only for a duty that applies new records or pages by itself. Others keep no room.
- Architect (2027-01-01): the room covers one article, not several in one question. So it stands only together with the next rule: whoever takes that one out has to measure the room anew.
- The second try of a refused article (`site-keeper-second-try.md`) begins only where the same room is left.

## Several new articles in one run?
- A run that read the web may publish one (`site-keeper-after-web.md`). So the check is asked about the first alone, both questions, and about the next only where that one was not published (`ws_keeper_second_ask_of()`, `ws_keeper_second_next()`; the ones left aside are `second_next` in the job's config).
- Once one is on the site the others stay proposals that nobody was asked about, each with its reason in the log. The same where what is left does not cover one more question.
- The next article comes before the second try, which is made only where none of them passed.
- A change that is no new article, and every article of a run that may write them all, is asked about together as before. What the writer is told and how many articles it writes did not change.

## What does the run say?
- Its `stopped` line has `why` ceiling, or share where the day has less left than the run, with `rest`, `step` and `room`. So the next wake, the carry-on and the count of failed runs read it as any other stop at that limit. The card: "It stopped writing: …".

Tests: `tests/site_keeper_allowance_test.php`, `tests/site_keeper_second_twice_test.php`.
Related: docs/memory/workspace/site-keeper-allowance.md, docs/memory/workspace/site-keeper-second.md, docs/memory/workspace/site-keeper-ceilings.md
