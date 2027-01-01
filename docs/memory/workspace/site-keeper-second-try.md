---
name: site-keeper-second-try
description: Site keeper: the one second try of a new article refused for sentences no source holds (site_keeper_second_try.php), what may go, and why nothing else rests on the kind; #23679
---

## Why is there a second try?
- Clean articles written from a source of two or three sentences were held for one sentence of their own (`site-keeper-short-source.md`). The check did not become milder: the writer is asked once to take the sentence out, and both questions are asked anew.

## When is it asked?
- Once in a job (`keeper_try` in its config), as the check's last answer is kept (`ws_assist_second_keep_own()`), where `ws_keeper_try_of()` finds a new article (`record_new`) that waits for the check's no alone, whose no is of the kind `unsourced` and whose named sentences (five at most) all stand in the article.
- Not for a page, a publication of a stored article, a chain, a list, a run that is stopped, out of its share or without room for both questions (`site-keeper-step-room.md`), an outside agent, a writer whose reading the site does not know, or sources that are missing or differ.
- Where any verdict of the job is `source_order` there is no try (`ws_keeper_try_opens()`): what else such a source says is not to be trusted (`site-keeper-whole-sentences.md`).
- The kind is the word of a model that read words from outside. It only opens a try that is held against the first text and gets two new answers: nothing else may rest on it.

## What does the writer get, and answer?
- Its own article and the sentences as they stand in it, marked as data, and a fixed text of the site. Never the reason or any other word of the check.
- Replacements (`edits`: field, from, to), not an article: the site makes the second proposal of them (`ws_keeper_try_rows()`), with every other field as it was.
- Its request carries the mark of the second check (`WS_KEEPER_TRY_NOTE`), so it reads nothing, writes nothing, does not decide how the job ended and counts on the keeper's share.

## What may the second text change?
- `ws_keeper_try_broken()` holds the two proposals against each other as the site stores them, attributes, title, summary and the site's own fields too. A named sentence goes, or loses one run of words that is no negation; everything else stays, in its order.
- What is left (chosen, not measured): 90 % of the first body without the named sentences, half of the first body, and one paragraph.

## What becomes of the two proposals?
- The first goes aside before the second is asked about, by nobody (`decided_by` 0), with "A shorter text took its place." and the check's reason: both stay on the card. `ws_keeper_older_aside()` is not used: it finds an older proposal by likeness, and two new records are never alike.
- `ws_assist_decide_set_aside()` changes a pending row only and says nothing, so the first is read again: where a person approved or refused it meanwhile their word stands, and the second is set aside and never asked about.
- A second text that breaks a rule is set aside, the first waits as before, and the run's record says which rule. No answer, a failure or an ended time: the first waits and the job is not failed.
- In the run's record both are `decided` with the status `replaced`: the first reads "A newer proposal took its place", a second text set aside carries `aside` and reads "The proposal was left aside". "Change not applied" is only for one that failed.
- Where the duty has its most waiting, the first is not counted against the second (`$instead` of `ws_keeper_rows_kept()`).
- The run is told of once, after the last answer (`ws_keeper_checked_told()`).

Tests: `tests/site_keeper_second_try_test.php`, `tests/site_keeper_second_try_guard_test.php`, `tests/site_keeper_run_test.php`.
Related: docs/memory/workspace/site-keeper-second-control.md, docs/memory/workspace/site-keeper-short-source.md
