---
name: site-keeper-second-twice-count
description: The count of 2026-12-31 on the Site keeper's second check asking twice (#23792): what two yeses let through, why that missed the wrong dates a real run passes, what clean articles lost, the cost
---

## What was counted?
- The landed code on a copy, every round apart, by the test side; the two-yes sums were added by hand. The rule itself: `site-keeper-second-door.md`.

## What did two yeses let through?
- 62 articles carrying a publication date that nothing grounds: 4 got a yes at the first asking, 8 at the second, none at both. A single question passed 12 of 124.
- Those questions carried excerpts of earlier articles beside the sources, which a run's own check is not given. So the figure did not measure the real path.

## What does the real path let through?
- Asked as a run asks, on a copy the same day: a wrong publication date passed the check for 20 of 60 articles before the second try's code and for 16 of 60 with it.
- Why: the check is not told that an address has no "Time:" line, and the rule lets the date on that line pass without a quote (`ws_keeper_facts_text()`, `ws_keeper_facts_rules()`); a check that sees no such line can take it as given.
- Tried: a line `Time: not known` under an address whose time the site did not read. On the earlier code 0 of 58 wrong dates passed with it; of 32 real articles 29 passed with the line and 28 without.
- The fix is #23850; the count on its head: `site-keeper-date-line-count.md`.

## What did clean articles lose?
- Of 33 untouched articles of real runs 32 got two yeses. 1 waited by the duty's own rule: its headline gave one source's word as a fact without saying whose.
- Of 22 with a correct date added 19 got two yeses and 3 waited for one no: the article above, one where it was unclear whose word a sentence gave, one where the added sentence stood against a link.

## What does the second question cost?
- One question takes about 8,200 tokens. A run of the night count took about 148,600, so the second question adds 5 to 6 in 100.

## What did a real run show?
- On the development site with the landed code (2026-12-31), one ordinary news item: the second question was asked twice by itself and both said yes, the article was published and the keeper's own visit found the page sound. The two questions took 12,710 tokens of the run's 149,988.
- The figures hold for the model they were counted on.

Related: docs/memory/workspace/site-keeper-second-door.md, docs/memory/workspace/site-keeper-after-web-count.md
