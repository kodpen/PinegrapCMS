---
name: site-keeper-research-own-sources
description: A Site keeper's duty with addresses of its own and web search on: what the research pass is told of them, and when a run whose research found too little keeps or loses its right to publish
---

# The research beside the duty's own sources

`site_keeper_research.php`, `site_keeper_research_run.php` (#24206).

## What is the pass told of the duty's addresses?

- Their host names, each once (`ws_keeper_research_sites()`), that the site reads them by itself in the same run, that
  they cannot be read in the pass, and that it is to search for other sources on the same subjects.
- Never the whole address: a path or a query can hold a key, and the words of a search go to an outside service.
- Before, it was told nothing: a duty whose words name its sources had the pass ask for addresses no search of its own
  had found, and each was refused. That refusal stays. What stands in the feeds is not handed to the pass.

## When is web search turned off in the job's settings?

- With a sheet: always. Without one (fewer than 3 checked facts, or search went off): where the duty has addresses of
  its own and no service of another server. `research` then holds `listed`. One or two facts count as none: they make no
  sheet and are dropped, so the writer knows the same as after a research that found nothing.
- Architect (2027-01-01): there the run keeps the right "Publishes after reading the web". It had been lost because
  the setting still said that the run may search, so what its writer knew could not be told. The writer of a duty that
  reads apart has no `search_web` in any case; its words come from `ws_keeper_source_read()` alone, which answers with
  checked facts.

## When is the right lost all the same?

- Where the duty has a service of another server: its answers are words nobody checked, so search stays on in the
  settings as before.
- By every other condition of `ws_keeper_after_web_listed()`: a source read whole, anything else from outside, words
  from outside that were not read apart.

## What if the duty's own addresses give no checked fact?

- Architect (2027-01-01): the search is not opened again. The run ends without an article and says why.
- `ws_keeper_research_refused()` refuses a new article or page, a step of a chain too, until one fact is kept; the
  run's record has the line "Refused: no source gave a checked fact to write an article from".
- `ws_keeper_research_closing()` adds the site's own sentence to the closing words, so it does not rest on the model.
  Not for a run that was cut, which says why it stopped, nor beside a new article that was written.
- A change of an older text is not refused here: the other guards answer for it.

## What keeps a publication without facts from the second check's yes?

`ws_keeper_facts_of()` gives null for a run that researched and holds no fact, whatever the setting says. With search
off it would else read as a run that had no sources, whose text is judged without quotes.

Tests: `tests/site_keeper_research_run_test.php`, `tests/site_keeper_research_test.php`.
Related: docs/memory/workspace/site-keeper-research-writer.md, docs/memory/workspace/site-keeper-after-web.md
