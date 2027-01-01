---
name: site-keeper-research-writer
description: How a Site keeper's article is written from its research: when a run starts with the pass, the check of the sheet, what the writer sees and reads, how a failed one ends, when the article goes out
---

# The writer after the research

`includes/workspace/site_keeper_research_run.php` and `site_keeper_research_check.php` (PR #23821).

## Which run starts with a research?

`ws_keeper_research_starts()`: a run of the Site keeper on Pinegrap AI whose duty reads apart ("Follow the news",
"Write a blog post") and has web search on, while the site offers it. Not a list job, a run that mends or goes on, nor
the run that waits for an article's day. A rehearsal does not research: it runs as before, with `search_web`.

## How does it go on?

In the run's own request, one action a step (`ws_ai_step()` asks `ws_keeper_research_step()` while the state holds
`research`): pass, check, writer. So its tokens count on that request, and a person's stop, the run's ceiling and the
gateway mark hold for it as for any step. Phase `new` is saved before the first call, so a try that failed is known as
one of the pass.

## What does the check of the sheet do?

One call a page, one a step, without tools or an address, over two lists: every sentence beside the page's quotes once
(`ws_keeper_research_check_sentences()`; the line that opens a list is one of its own), and its facts. The answer says
of each sentence whom it speaks to (`to`: w writer, r readers, n nobody, t a rule set for texts, u undecided) and which facts are facts.

- One `w` takes its page and its host off the sheet (`site-keeper-whole-sentences.md`); a page of that host not asked
  about yet is not asked, and the record names it all the same. A fact that stands in or behind a `u` or a `t` leaves, not
  its page. They count for the same sentence on every page (`ws_keeper_research_check_kept()`, after the last page).
- A sentence left out takes its page off, not the host; the record says so. Of the rest only what it names as a fact
  stays.
- An answer that cannot be read is asked for once more; then that page alone is not used. Only where no page could be
  judged the run fails.

It is not the check of the finished article (`site-keeper-second-facts.md`), which still runs.

## What does the writer see?

- A fresh context: no word of the pass, no words searched for, no `search_web`. The job's config holds `research`
  (sheet, searches, pages) and `web_search` false.
- `read_outside_source` `list` names the sheet's addresses under `researched`, beside the duty's own. Reading one
  answers with its kept facts: no fetch, no call. They count as facts of the run for the second check.
- Another address of the web is refused as "not listed".

## When does the article wait?

- It goes on the site by itself only in a duty whose permission holds "Publishes after reading the web"
  (`ws_keeper_facts_why()` asks `ws_keeper_after_web_lets()`), and after two yeses of the second check.
- In every other duty it waits with the reason `words`; one press publishes it. The plain right to publish and
  `outside_texts` do not let it out, as pages nobody listed are behind it.
- With or without that right: one answer `source_order` holds it (`second`), and a research that kept no fact waits as
  `refused` or `factless`.
- The draft is saved by itself either way. The switch's line on the card names the pages found by searching where the
  duty searches and the site offers it.

## How does it end without an article?

- Fewer than 3 checked facts (`WS_KEEPER_RESEARCH_LEAST`): with addresses of its own the duty goes on as one that did
  not research (web search stays on, so it waits as before); without, it ends saying it found no source.
- No search was answered: the run is failed with the service's reason, never "no source found".
- A model that fails: the run is failed and says whether the pass or the check did. The service's sentence ends that
  text, as `ws_keeper_server_cut()` reads the ending.

## What does it count in the estimate?

8 pages a run more, each with 6,000 tokens for its reading and 5,500 for its check (`WS_KEEPER_RESEARCH_CHECK_COST`; counted
2026-12-31: median 4,192 in and 1,080 out a page, rounded up). A plan kept before has its old figure.

Tests: `tests/site_keeper_research_run_test.php`.
Related: docs/memory/workspace/site-keeper-research-pass.md, docs/memory/workspace/site-keeper-research-record.md, docs/memory/workspace/site-keeper-after-web.md
