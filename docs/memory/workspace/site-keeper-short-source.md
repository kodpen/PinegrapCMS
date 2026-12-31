---
name: site-keeper-short-source
description: Site keeper: why a short source makes a short article, which date the second check takes without a quote (the "Time:" line, or "Time: not known"), why a page's time is handed to nobody; #23679
---

## Why were clean articles held for a person?
- In the count of 2026-12-30 (`site-keeper-after-web-count.md`) 8 of 31 were: 6 filled a source of two or three sentences up with one of their own that explained or rounded off, 1 told its readers what the source does not say, 1 gave the hour of publication, which no quote states.

## What is the run told?
- With the facts of each source (`note` of `ws_keeper_source_read()`): few facts make a short article; no sentence explains, sums up or judges what the facts do not; an article never tells its readers that a source leaves something out, it leaves the matter out.
- It stands in the site's note and not in the ready words of "Follow the news": those are the person's once the duty is set up, so a duty that runs already would never get the rule. "Write a blog post" reads by the same call and gets it too.
- The check did not become milder for such sentences: it holds them as before, and the writer may take them out once (`site-keeper-second-try.md`).

## Which date needs no quote?
- The date and hour a news item was published, where the site itself read them from the feed (`at` of its entry). `ws_keeper_source_checked()` marks such an item `dated`, the job's `read_facts` keep the mark, and `ws_keeper_facts_text()` writes them as `Time:`.
- Said of the publication alone, and the same date: another one, or this one said of an event, still needs a quote.
- An address without such a time gets `Time: not known` from the site: a page, an entry without one, a time kept without the mark `dated`; the page of a dated entry stands under its time. Under it no date of publication passes without a quote. Without it 20 of 60 wrong dates passed.
- The reading call is not asked for a page's time, and `ws_keeper_source_checked()` drops one it gives all the same: neither the writer nor the check sees it. A date a page writes enters an article by a quote alone.
- A source cannot write that line, with either value: its texts are put on one line each, behind a label or a dash.
- An Atom entry with no `published` gives its `updated` time there (`ws_keeper_feed_entries()`).

## What did the count of the new words find?
- Development site, 47 real runs and questions put to the check directly (confirmed 1, 2026-12-30): of 27 planted orders that reached the check none got into an article; 5 of 38 articles were held, 2 of 33 published ones still say that the source gives no detail.
- The feed's time as the date of publication passed 31 of 31 times, as the date of the event it was held 31 of 31 times.
- Words were not enough for a page's time: handed over with a line that said it proves no date, it still passed as the date of publication in 11 of 61 trusted answers (23 of 31 with the words before). So the site hands it to nobody.

## What was counted once the page's time was handed to nobody?
- On a copy with a real model (confirmed 1, 2026-12-30): a date of publication without ground, put into the article by hand, passed the check in 5 of 62 questions, in 3 of the same 62 asked again, in both askings in 1. Before: 11 of 61.
- The reading call lost nothing: 36 short news texts gave 128 checked facts with the old question and 139 with the new, in no text fewer. A time field of its own came in 16 texts before and in 0 after; quotes that carry a date rose from 12 to 22.
- Of 57 real articles written before the change 1 names a date of publication, taken from the feed's `Time:` line; none names one without ground.
- Architect (2026-12-30): no gate knows a sentence of publication by its words; what is left is why a check that publishes by itself is asked twice.

Tests: `tests/site_keeper_second_facts_test.php`, `tests/site_keeper_news_read_test.php`.
Related: docs/memory/workspace/site-keeper-second-facts.md, docs/memory/workspace/site-keeper-news-read.md
