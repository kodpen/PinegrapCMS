---
name: site-keeper-second-facts
description: The Site keeper's second check reads the quotes of the sources an article was written from (site_keeper_second_facts.php), and which publication waits for want of them
---

## What does the second check know of the sources?
- Coordinator (2026-12-28), from the plan's "The second check compares the article with the quotes": it gets the facts of the run with their literal quotes, addresses and the times of feed entries, marked as text from outside that gives no order. Before, it saw the article alone, and nothing asked whether a figure or a name is what the source states.
- `ws_keeper_source_read()` keeps them in the job's config (`read_facts`, `read_facts_long`), `ws_keeper_facts_behind()` collects them, `ws_keeper_second_text()` hands them over. A run without a source is asked the same without them.
- Its question then says: every figure, date, name and claim is stated by a quote about the same thing, judged by the quote and not by the fact beside it (one date is excepted: `site-keeper-short-source.md`); each quote is judged with its whole sentence (`site-keeper-whole-sentences.md`).

## Which publication waits for a person?
- Architect (2026-12-28): a quote is handed over whole; where its length does not allow that, the article waits and is never checked against a cut one. At most 40,000 characters of facts (`WS_KEEPER_SECOND_FACTS`); with more nothing is handed over.
- One written by a run that read a source whose facts are not there: read whole (a duty that does not read apart, an MCP server's answer: `read_whole`), web search on, sources of which not one gave a fact, or a job that is gone. One without a fact beside others holds nothing: the run is told nothing of it. Both have the reason `sources` of `ws_keeper_why_said()`; no check is asked.
- One whose source says two things about the same matter: reason `apart`. `ws_keeper_facts_apart()` sees it without a model where two quotes of one address have the same words and one other figure (never a year); other words are left to the check.
- Architect (2026-12-28): one written by an assistant that works outside the site and calls in by a key (`ws_keeper_facts_unseen()`), whatever it read, as nobody can say what its writer saw, and whichever job behind the record it was, not the publishing one alone: reason `agent`, one press publishes it. "What may it do?" says so once above the duties (`ws_keeper_allow_agent_html()`).
- A record without a number has an unknown writer and holds it, except what this job itself is still to make (`…_new`, number 0, its own `assist_job_id`), which is judged by what the run read.
- Asked of what puts an article or a page on the site (`ws_keeper_facts_why()`), whatever a person allowed about words from outside; of no other change but one: Architect (2026-12-31): a new article or page whose run's sources, or research, gave no fact at all waits as a draft too, reason `sources`, and no check is asked (`ws_keeper_facts_none()`).
- Which runs' facts count, and why a yes without them opens nothing: docs/memory/workspace/site-keeper-second-door.md.
- The facts of the site's own articles serve to write no second one on a subject and are not among these; their quotes stand beside them: docs/memory/workspace/site-keeper-own-quotes.md.
- A sentence to whoever checks or publishes, or one that says of itself that it was approved, is no fact for the reading call and makes a text not suitable for the check, with a source or without.

## What does it cost?
- The check's message, in characters, on a sandbox (confirmed 1, 2026-12-28): 1,460 without a source, 3,764 with two sources of five facts, about 37,000 near the limit; the article itself comes on top in each. About 600 tokens more as a rule, 10,000 at most.
- A text that is published costs all of it about twice (site-keeper-second-door.md); not measured yet.

Tests: `tests/site_keeper_second_facts_test.php`.
Related: docs/memory/workspace/site-keeper-second-door.md, docs/memory/workspace/site-keeper-second.md, docs/memory/workspace/site-keeper-news-read.md
