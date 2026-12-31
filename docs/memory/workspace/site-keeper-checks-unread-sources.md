---
name: site-keeper-checks-unread-sources
description: What the Site keeper does with a web source, a fact, a plan or a second answer that a pattern could not read to its end: it waits
---

## What does each check answer of a text it could not read to its end?
The rule stands in `site-keeper-before.md` (`ws_keeper_reading()`): not read is not clean, and never an empty text.
- A source (`site_keeper_news_read.php`): `ws_keeper_source_whole()` asks before the reading call is paid; the run is told the source could not be read and what is new there waits. A fact that was not read is not let through, and the source counts as not read, never as "nothing could be proved".
- The research pass: the page is `unread` (`site-keeper-research-pass.md`). The sheet's check is not asked when a line of the sheet was not read: the run fails and nothing is handed to a writer.
- The facts behind an article (`site_keeper_second_facts.php`): the publication waits with `sources`, not with `apart`, which would say that the source contradicts itself. An answer whose records were not read counts as one of an unknown writer.
- The plan (`site_keeper_plan.php`): a duty whose `ready` was not read may do nothing (`can` false), a right whose words were not read is not given, and in a changed plan it is offered turned off, not as asked for on new words.
- The second try (`site_keeper_second_try_guard.php`): held as a text something was added to.
- The second assistant's answer: where a line was not read, no proposal gets a yes, as that line may have been the refusal. This holds for every "Second pair of eyes", not for the Site keeper alone.
- The added text of the check (`site_keeper_second_control.php`) keeps the beginning of the text it is made from.

## What replaced the research pass's own guard?
- `ws_keeper_source_whole()`; the pass has no guard of its own any more. A function that reads for a check takes `&$read` as its last argument and hands it on.

## Does an ordinary text ever wait for this?
- Measured 2026-12-31 (PHP 8.6), old and new code side by side over 7,134 files as sources, sheets, plans, answers and articles: 870,279 answers, none different. (confirmed 1, 2026-12-31)
- Ordinary text is read to its end at 64 KB (the most of one address) and 1 MB with `pcre.jit`, at 64 KB without it.
- A new pattern there gives nothing back where nothing follows it (`++`, `*+`), so that it does not stop early.

Tests: `tests/site_keeper_reading_sources_test.php`, `tests/site_keeper_reading_test.php`.
Related: docs/memory/workspace/site-keeper-before.md, docs/memory/workspace/site-keeper-research-pass.md, docs/memory/workspace/site-keeper-second-facts.md
