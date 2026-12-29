---
name: site-keeper-news-waiting
description: Site keeper, news of a followed source that no run was given yet: when an entry counts as seen, the order and the bound of the waiting list, and where what falls off it is told
---

## When does an entry of a followed source count as seen?
- Only once a run that ended well (`ws_keeper_news_run()`: done, or waiting for a person) was given it: `news_given` of the job's config, address => marks, written by `ws_keeper_source_read()` after the reader answered.
- "Nothing in this source could be proved" marks the entries that were read, no other.
- An entry whose matters were left out for length waits too: the answer is made to fit before it is counted (`ws_keeper_source_fitted()`, `ws_keeper_source_given()`). Of ten long ones some stood in no answer and counted as seen.
- What a run was not given waits on (`wait` of the duty's row): entries beyond the ten one reading takes, a source the reader failed on, a source the run never opened, all of a failed or cut run except what it wrote of.
- Symptom before (#23206): a weekly duty with 14 new entries told ten; the four others were older than the limit at the next look and were lost.

## In which order, and how long does it wait?
- Whatever its age. The limit of two days (`WS_KEEPER_NEWS_OLD`) is asked only of an entry met for the first time.
- The longest waiting first, then the new ones by their time, the oldest first (`ws_keeper_news_queued()`); the reader is given them in that order.
- A source that cannot be read now, or that the look had no time for, keeps what waits and starts no run.

- The run reads the waiting list anew from the table: when look and job share one process, the copy of the request is older than the look.
- A run a person started has no waiting list: it is told how many entries it was not given and says so.

## How much of its sources is one run given?
- 20,000 characters together (`WS_KEEPER_SOURCE_RUN`), 4,000 a source at least: five sources a run. `source: list` names those five, the longest waiting list first, so each has its turn (`ws_keeper_sources_new()`).
- Each later turn sends the answers again, and a run ends at 100,000 tokens. Sandbox, real `job.php`, stand-in model, 8 feeds with 12 new long entries each, 4 characters a token: at 40,000 the run was cut at 99,292 after its reads; at 20,000 five sources and four more turns took 84,216, and all 96 entries were given within four wakes. (confirmed 1, 2026-12-29)
- Known limit: a run that needs about seven more turns is cut, and a cut run gives nothing away as seen: the next wake reads the same entries.

## What falls off the list, and who is told?
- 50 entries of a feed wait at most (`WS_KEEPER_NEWS_WAITING`): of more the oldest fall off and count as seen. An entry that left its feed unread falls off too.
- They are counted (`fell`). The next run that reads the source writes "News left unread" with the number into its record, once, and is told to say it in its closing words; the count goes only then (`news_fell` of the job's config).
- Lines of a page are not counted: they change all the time, and a page is always given whole.
- Known limit: an entry published anew under another time counts as one that left and one that came.

Tests: `tests/site_keeper_news_test.php`, `tests/site_keeper_news_read_test.php`.
Related: docs/memory/workspace/site-keeper-news.md
