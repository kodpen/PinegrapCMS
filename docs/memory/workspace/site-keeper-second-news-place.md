---
name: site-keeper-second-news-place
description: Site keeper: an old sentence right after something new in a live article counts as new, on top of the text too; where the writing run puts news
---

## When is an old sentence new because of what stands before it?
- Architect (2027-01-01): an old sentence with something new right before it is new, in its paragraph or at the end of the one before (`ws_keeper_stood_after_new()`). Only that one sentence; a heading between the two breaks "right before".
- Why: "They were fined in 2019." says something else after news about somebody else.
- Accepted: news in the middle of an article always waits for a person.

## What of news on top of the article?
- Architect (2027-01-01): the same: the article's first old sentence right after it is new, without an exception. A word it shares with the title does not tell whom it speaks of, and the code does not read that.
- So news on top waits where the check finds no source for that sentence; a heading after the news keeps the old text old.
- Found and not taken: on 15 texts "the first old sentence names a proper name of the title itself" told wrong from clean. Its limits: a sentence's first word always has a capital, so has every word of some titles, and there was one wrong and one clean text per language. Whoever wants news on top published by itself starts there.
- At the end nothing old stands after the news but the line of sources and the note about AI, which stay old letter for letter.

## Where does news go in a standing article?
- Owner (2027-01-01): news added to a standing article goes to its end, above the sources. Why: the old sentence below news on top is read as part of the news, and there is no rule that tells this apart reliably.
- A run whose duty may change records by itself is told that what it adds goes at the end of an article and nowhere else, above the line of sources and the note about AI. Other runs read nothing of it.
- The place is named in one spot of the code, `ws_keeper_stood_writer()` (told in `ws_keeper_wake_brief()`).
- The code does not refuse another place: it only leaves the sentence below the news off the list of old ones, and the check's no holds the change.

Tests: `tests/site_keeper_second_stood_test.php`.
Related: docs/memory/workspace/site-keeper-second-old-sentences.md
