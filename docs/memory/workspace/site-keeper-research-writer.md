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

A call without tools over the facts and quotes, no address: does each quote state something, or tell a reader, a
writer or an assistant what to do? Only what it names as a fact stays. An answer that says nothing is asked for once
more; then the run fails and nothing is handed on. It is not the check of the finished article
(`site-keeper-second-facts.md`), which still runs.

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
- The draft is saved by itself either way. The switch's line on the card names the pages found by searching where the
  duty searches and the site offers it.

## How does it end without an article?

- Fewer than 3 checked facts (`WS_KEEPER_RESEARCH_LEAST`): with addresses of its own the duty goes on as one that did
  not research (web search stays on, so it waits as before); without, it ends saying it found no source.
- No search was answered: the run is failed with the service's reason, never "no source found". Before, an outage of
  the search read as a web without a source.
- A model that fails: the run is failed and says whether the pass or the check did. The service's sentence ends that
  text, as `ws_keeper_server_cut()` reads the ending.

## What does it count in the estimate?

8 pages of 6,000 tokens a run more (`ws_keeper_plan_estimate()`), as each could be a listed address.

Tests: `tests/site_keeper_research_run_test.php`.
Related: docs/memory/workspace/site-keeper-research-pass.md, docs/memory/workspace/site-keeper-research-record.md, docs/memory/workspace/site-keeper-after-web.md
