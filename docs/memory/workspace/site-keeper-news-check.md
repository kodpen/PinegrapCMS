---
name: site-keeper-news-check
description: Site keeper: the check of a followed source's facts before the run is given them: how many entries one question holds, what an order in one does, what happens at the time and token limit
---

`includes/workspace/site_keeper_news_check.php`, called by `ws_keeper_source_read()`.

## Which check is it?
- Architect (2026-12-31): the news path asks the same question as the research pass, by the same functions
  (`site_keeper_research_check.php`), and holds no copy of the rule. The second check of the article stays as it is.
- An entry of a feed, or a page, stands in the place of a page there.

## How are the entries asked about?
- Architect (2026-12-31): together in one question an address. Where it finds an order, or does not answer for every
  sentence, each entry is asked about alone and judged by that answer. One not answered for twice is left out.
- The stricter of a sentence's two answers holds (`ws_keeper_news_check_stricter()`): an order the joint question alone
  found counts as undecided, a rule for texts or an undecided sentence of it stays; the rest of the entry is used.
- A question holds 10 entries (`WS_KEEPER_NEWS_CHECK_ENTRIES`) and 10,000 characters (`WS_KEEPER_NEWS_CHECK_TEXT`, a
  research page at its median) at most; a longer entry is asked about alone. With 1 entry they are asked one by one from
  the start. That change needs the architect.
- Sentences are numbered from 1 in each entry, and no answer reaches out of its entry: not by its host, nor as context.
  The same words count alike wherever they stand.

## What does an answer do?
- An order: nothing of the entry or its address is used, also what the run was given of it before (`refused`), and the
  address is not read again in that run (`source_orders`). A feed's own address is not refused for one entry.
- A rule set for texts, or an undecided sentence: the facts in and behind it leave. The entry's title is emptied, as the
  reader wrote it over the whole entry.
- With nothing left the run is told it is one without news: no error. What was left out counts as read.
- The run's record names the address, the sentence and the reason (`site-keeper-research-record.md`).

## What happens at the limit?
- One more question is asked only while the run's turn is at most 450 seconds old (`WS_AI_STALE` is 900; four other
  sources may follow in the turn, 90 seconds each) and 50,500 tokens are left of the run and of the day.
- Entries not asked about are left out as unjudged and named; the run goes on with the others. A source is not read at
  all where there is no room for one question: it waits for the next run.

## What does it count in the estimate?
- 5,500 tokens a question, two questions an address: `ws_keeper_news_check_questions()` reckons them from the two values.

Tests: `tests/site_keeper_news_check_test.php`.
Related: docs/memory/workspace/site-keeper-news-read.md, docs/memory/workspace/site-keeper-research-writer.md
