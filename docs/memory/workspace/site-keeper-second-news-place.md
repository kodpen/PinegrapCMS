---
name: site-keeper-second-news-place
description: Site keeper: an old sentence right after something new in a live article counts as new; the exception for news on top, by a word of the title; where the writing run puts news
---

## When is an old sentence new because of what stands before it?
- Architect (2027-01-01): an old sentence with something new right before it is new, in its paragraph or at the end of the one before (`ws_keeper_stood_after_new()`). Only that one sentence; a heading between the two breaks "right before".
- Why: "They were fined in 2019." says something else after news about somebody else.
- Accepted: news in the middle of an article always waits for a person.

## What of news on top of the article?
- The one exception: the article's first old sentence stays old where it shares a word with the title (`ws_keeper_stood_names()`). Words of five letters or more, the same in their first five; İ, I, ı and i are one letter; a number is no word.
- The sentence's own first word does not count ("Their", "These", "Onlar" open a sentence). There is no list of pronouns.
- No title, or no such word in it: new. A heading above the news changes nothing.
- Architect (2027-01-01): the title is the one that stood on the site before the run, read from the record. Where a change alters the title, every sentence is new.
- Accepted: clean news on top waits more often that way.

## What is the limit?
- The code does not read whom a sentence speaks of: it measures only the place and the title's word. A first sentence that carries a word of the title and still speaks of somebody by a pronoun stays old.
- The share of articles written by people that have such a word is not known.

## What is the writing run told?
- A run whose duty may change records by itself is told that what it adds goes at the top of an article or at its end, nowhere between (`ws_keeper_stood_writer()`, in `ws_keeper_wake_brief()`). Other runs read nothing of it.

Tests: `tests/site_keeper_second_stood_test.php`.
Related: docs/memory/workspace/site-keeper-second-old-sentences.md
