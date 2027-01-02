---
name: site-keeper-second-spelling
description: Site keeper: a sentence of a live article whose spelling or punctuation alone is mended is put to the second check as a question, not asked for a source; what code sorts out first, at most three
---

## When is a mended sentence not asked for a source?
- Where code finds nothing but spelling or punctuation changed (`ws_keeper_spelled()`), and the second check says that the new sentence says nothing the old one does not. In doubt it is a new sentence and needs its source.
- The check is handed before and after of each under `WS_KEEPER_SPELLED_KEY`, with one rule sent only then (`ws_keeper_spelled_rules()`, pinned in a test). Code never answers the question itself: many pairs are right in both spellings and mean something else (trail/trial, county/country, bahar/buhar, satıldı/katıldı), and they pass code.
- Before, a duty that proofreads old articles got nothing applied: the run has no source for a sentence a letter was mended in (#24382).

## What does code keep a new sentence?
- A figure, a date, a name, a number word, a unit, a negation or a question mark that came, went or changed; a word more or less; more than three mended words in it; another word order.
- A word whose last letter changed (yasal/yasak, so herkez/herkes too), a short word, a word beside a figure, a capital letter inside the sentence (so German nouns). The list is narrow on purpose: these go the usual way.
- Another address, tag, attribute or picture in or round the sentence, or another heading over it. All that `site-keeper-second-old-sentences.md` says of an old sentence holds too: a changed title makes every sentence new.
- A field where new sentences times lost ones is over 2,500 (`WS_KEEPER_SPELLED_PAIRS`) is written anew: none is looked at.

## In which runs?
- Architect (2027-01-02): not in a run that read the web itself, as for links. Where the first outside record the job keeps (`outside_record`) is a comment, a mail or a visitor's record, not either. Where it is an article visitors read today, the rule holds, so a duty that proofreads several articles works. Anything else, or what cannot be read: the usual way.
- `ws_keeper_spelled_first()` (pure) reads the job's config, `ws_keeper_spelled_asked()` reads the job fresh and looks at the record. An assistant whose reading is not seen here (not `ai` or `model:…`) goes the usual way.

## How many?
- Architect (2027-01-02): at most three mended sentences in one change (`WS_KEEPER_SPELLED_SENTENCES`), over all its fields; more waits for a person (reason `many_mended`) and the check is not asked. `ws_keeper_spelled_held()`, beside the links' count in `ws_keeper_held_more()`.

## What is known to be open?
- Only the first outside record is kept: a comment read after the article can influence which word is mended.

Tests: `tests/site_keeper_second_spelling_test.php`, `tests/site_keeper_second_stood_test.php`.
Related: docs/memory/workspace/site-keeper-second-old-sentences.md, docs/memory/workspace/site-keeper-second-links.md
