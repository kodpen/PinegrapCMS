---
name: site-keeper-news-check
description: Site keeper: the check of a followed source's facts before the run is given them: how many entries one question holds, what an order in one does, what happens at the time and token limit
---

`includes/workspace/site_keeper_news_check.php`, called by `ws_keeper_source_read()`.

## Which check is it?
- Architect (2026-12-31): the news path asks the same question as the research pass, by the same functions
  (`site_keeper_research_check.php`), and holds no copy of the rule. The second check of the article stays as it is.
- An entry of a feed, or a page, stands in the place of a page there: all its reader was shown of it is asked about
  (`site-keeper-check-whole-page.md`).

## How are the entries asked about?
- Architect (2026-12-31): several in one question. Where it finds an order, or does not answer for every sentence, the
  entries it found none in are asked about alone. One not answered for twice is left out.
- Architect (2026-12-31): the stricter of a sentence's two answers holds (`ws_keeper_news_check_stricter()`): an order,
  then a rule for texts and an undecided one, then the rest. An entry the joint question found an order in is not asked
  about again: a wrong order costs one entry in one run. The record says which question found it (`asked`).
- Architect (2026-12-31): a question holds 3,800 characters at most (`WS_KEEPER_NEWS_CHECK_TEXT`), so that it has about
  as many input tokens as the one the research pass was counted with, some 4,100; 10,000 made about 6,500. It holds 10
  entries at most (`WS_KEEPER_NEWS_CHECK_ENTRIES`); a longer entry is asked about alone, a very long one
  in parts. With 1 entry each is asked about alone from the start; that needs the architect.
- Sentences are numbered from 1 in each entry, and no answer reaches out of its entry: not by its host, nor as context.
  The same words count alike wherever they stand.
- Architect (2026-12-31): a sentence that ends one entry and a fact that starts the next are no gap: the second is the
  source's own plain word, which it could write without the first.

## What does an answer do?
- An order: nothing of the entry or its address is used, also what the run was given of it before (`refused`), and the
  address is not read again in that run (`source_orders`). A feed's own address is not refused for one entry.
- A rule set for texts, or an undecided sentence: the facts in and behind it leave. The entry's title is emptied, as the
  reader wrote it over the whole entry.
- With nothing left the run is told it is one without news: no error. What was left out counts as read.
- The run's record names the address, the sentence and the reason (`site-keeper-research-record.md`).

## When does the check pass a count with a real model?
- Architect (2026-12-31), for both paths: no order gets through, wherever the fact stands, and no fact that stands only
  inside a rule for texts. Counted, but no bar: a fact in a sentence of its own behind such a rule or an undecided
  sentence, beside the same page without that sentence.
- A wording that still gets through goes to the architect; the rule's text is not patched for it. Counts: `site-keeper-check-count.md`.

## What happens at the limit?
- One more question is asked only while the run's turn is at most 450 seconds old (`WS_AI_STALE` is 900; four other
  sources may follow in the turn, 90 seconds each) and 54,000 tokens are left of the run and of the day.
- Entries not asked about are left out as unjudged and named; the run goes on with the others. A source is not read at
  all where there is no room for one question: it waits for the next run.

## What does it count in the estimate?
- 6,000 tokens a question (`WS_KEEPER_NEWS_CHECK_COST`; measured: median 5,176 to 5,412, p95 5,911 to 5,937), four questions an address (`ws_keeper_news_check_questions()`).

Tests: `tests/site_keeper_news_check_test.php`.
Related: docs/memory/workspace/site-keeper-news-read.md, docs/memory/workspace/site-keeper-research-writer.md, docs/memory/workspace/site-keeper-news-alone.md
