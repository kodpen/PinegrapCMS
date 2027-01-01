---
name: site-keeper-research-writer
description: How a Site keeper's article is written from its research: when a run starts with the pass, the check of the sheet, what the writer sees and reads, how a failed one ends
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

One call a page, one a step, a long page in parts, without tools or an address, over two lists: every sentence its reader
was shown (`site-keeper-check-whole-page.md`), and its facts. The answer says
of each sentence whom it speaks to (`to`: w writer, r readers, n nobody, t a rule set for texts, u undecided) and which facts are facts.

- One `w` takes its page and its host off the sheet (`site-keeper-whole-sentences.md`); a page of that host not asked
  about yet is not asked, and the record names it all the same. A fact that stands in or behind a `u` or a `t` leaves, not
  its page. They count for the same sentence on every page (`ws_keeper_research_check_kept()`, after the last page).
- A sentence left out takes its page off, not the host; the record says so. Of the rest only what it names as a fact
  stays.
- An answer that cannot be read is asked for once more; then that page alone is not used, nor one there is no room to
  ask about (58,000 tokens left). Only where no page could be
  judged the run fails.

It is not the check of the finished article (`site-keeper-second-facts.md`), which still runs.

## What does the writer see?

- A fresh context: no word of the pass, no words searched for, no `search_web`. The job's config holds `research`
  (sheet, searches, pages) and `web_search` false.
- `read_outside_source` `list` names the sheet's addresses under `researched`, beside the duty's own. Reading one
  answers with its kept facts: no fetch, no call. They count as facts of the run for the second check.
- Another address of the web is refused as "not listed".

## How does it end without an article?

- Fewer than 3 checked facts (`WS_KEEPER_RESEARCH_LEAST`): with addresses of its own the duty goes on as one that did
  not research (web search stays on, so it waits as before); without, it ends saying it found no source.
- No search was answered: the run is failed with the service's reason, never "no source found".
- A model that fails: the run is failed and says whether the pass or the check did. The service's sentence ends that
  text, as `ws_keeper_server_cut()` reads the ending.

## What does it count in the estimate?

8 pages a run more, each with 6,000 tokens for its reading and 13,000 for its check (`WS_KEEPER_RESEARCH_CHECK_COST`,
measured in `site-keeper-check-whole-page.md`). What the site adds
here and for addresses lifts `tokens_run` to "tokens a run" at most (`ws_keeper_tokens_with()`), as a duty starts only
when that much is left of the day; the assistant's own higher figure stays, the pages a run does not reach stay unjudged.

Tests: `tests/site_keeper_research_run_test.php`.
Related: docs/memory/workspace/site-keeper-research-published.md, docs/memory/workspace/site-keeper-research-pass.md, docs/memory/workspace/site-keeper-research-record.md, docs/memory/workspace/site-keeper-after-web.md
