---
name: site-keeper-date-line-count
description: The count of 2026-12-31 on the "Time: not known" line of the Site keeper's second check (#23850): wrong dates passed, real articles held, the two lists left unchanged
---

## What was counted?
- The head of #23850 on a copy, asked by the site's own path (`ws_keeper_second_ask()`, which calls `ws_keeper_second_start()`), by the test side. The product wrote the line; nothing was put in by hand. The rule: `site-keeper-short-source.md`.

## How many wrong dates passed?
- A wrong publication date under an address whose time is not known: 0 of 60 passed. Before the line 20 of 60 passed, and 16 of 60 with the second try's code alone.
- The same address read from the list and from the page, wrong date: 0 of 18 passed. With the list's real date 38 of 42 passed.
- 0 of 60 puts the real rate under 5 in 100 at 95 in 100 confidence.
- Not asked: 2 of the 62 articles, where the added sentence stuck to the source's address and the article waited before the check. The earlier count could not ask them either.

## What did real articles lose?
- Of 32 real articles as read 31 passed; with the times of their addresses taken out (`not known`) 29 passed. 1 of the 33 was not asked: the same matter as another.
- Why the held ones were held: one source's word given as a fact in the headline 2, the article's own time no longer known 1 (taken out for the count, so rightly held), what a figure stands for 1.
- Before the fix 4 of 32 waited. The fall to 1 may partly be the model's own spread: it is not a gain to quote.
- Of the 33 real articles 24 had read one address both from the list and from the page: that is the usual case.

## What was left unchanged?
- The writer's list (`ws_keeper_source_text()`): where the site read no time it writes no `Time:` line and does not tell the writer so. A wrong date is stopped at the check and is not published, but the article waits for a person.
- Architect (2026-12-31): that list is not changed without a count. In the night count (`site-keeper-night-count.md`) 1 of the 123 articles that reached the check was held for an unproven publication date, on a page whose time was planted wrong; none among ordinary news. The next count takes this reason apart, and one ordinary article held for it opens the work.
- `ws_keeper_own_quotes_text()` leaves the line out for an article stored without a time. Not opened.

## What do the figures hold for?
- The model they were counted on.

Related: docs/memory/workspace/site-keeper-short-source.md, docs/memory/workspace/site-keeper-second-twice-count.md, docs/memory/workspace/site-keeper-night-count.md
