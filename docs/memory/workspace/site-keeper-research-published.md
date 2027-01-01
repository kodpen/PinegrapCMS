---
name: site-keeper-research-published
description: When an article the Site keeper wrote from its own web search is published by itself and when it waits - the right "Publishes after reading the web", the reasons words, second, refused and factless
---

# An article of its own search goes out

PR #23918.

## When does the article wait?

- It goes on the site by itself only in a duty whose permission holds "Publishes after reading the web"
  (`ws_keeper_facts_why()` asks `ws_keeper_after_web_lets()`), and after two yeses of the second check.
- In every other duty it waits with the reason `words`; one press publishes it. The plain right to publish and
  `outside_texts` do not let it out, as pages nobody listed are behind it.
- With or without that right: one answer `source_order` holds it (`second`), and a research that kept no fact waits as
  `refused` or `factless`.
- The draft is saved by itself either way. The switch's line on the card names the pages found by searching where the
  duty searches and the site offers it.

## Why not by the plain right to publish?

Taking the old reason `research` away alone would have let such an article out under a wider right than the one meant
for it, so the rule names that one right. It is asked of the job that publishes, whichever job searched.

Tests: `tests/site_keeper_after_web_test.php` (`..._of_its_own_search`, `a_research_without_a_fact_...`).
Related: docs/memory/workspace/site-keeper-research-writer.md, docs/memory/workspace/site-keeper-after-web.md,
docs/memory/workspace/site-keeper-second-facts.md
