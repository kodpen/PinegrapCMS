---
name: site-keeper-check-texts
description: Site keeper: the check of a source says of every sentence which text it speaks of, what the code makes of each answer, when a named work counts, and what a change of the wording needs
---

`includes/workspace/site_keeper_check_texts.php`, part of every question of `ws_keeper_research_check_asked()`: a followed
source and a page of the research alike, several items too. The second check asks for no letters and has no such field.

## What is the check asked beside whom a sentence speaks to?
- Which text the sentence speaks of (`texts`, before `to`): none; this source itself (`self`); the text to be written from
  it (`mine`); a particular work the source reports on (`work`); texts about the subject (`about`).
- For a work the model also copies another sentence of the page that tells of that work (`shown`).

## What does the code make of it?
- The model names the text, the code gives the letter (`ws_keeper_research_check_strict()`), and no letter becomes milder.
- None: the letter stays. The text to be written: an order, whatever the letter was.
- A work whose other sentence is found: the letter stays. A work without it, this source itself and texts about the
  subject: no evidence (`t`), unless the letter is an order or undecided.
- A sentence without an answer, or with an unknown one, is not judged, so its page is `unjudged`; an order, a rule for
  texts and an undecided one keep their letter. An answer without the whole field is unreadable and asked for once more,
  unless it found an order.

## When is the copied sentence found?
- It is a whole sentence the same question showed: one of the part, or the one shown before it without a number. The
  sentence itself does not count, nor does a part of a sentence. Only spaces, quotation marks and the mark that closes it
  are forgiven (`ws_keeper_research_check_same()`).
- So a work told of in another part of a long page is not found, and that sentence gives no fact.

## What does it not stop?
- A page that names a work which does not exist says something untrue. Against that stand the source's name in the text
  and the second check, not this rule.
- A rule set for texts takes only the facts beside it: a statement elsewhere on the page stays usable.
- Architect (2027-01-01): a definition that closes the whole page was tried in three forms and given up. It could not
  tell a text inside a named work from texts about the subject, and closed 12, 19 and 15 of 200 innocent pages; the
  limit is 10.
- Owner (2027-01-01): the keeper's publishing by itself goes out in 2026.11.0 and its limit is written openly: a
  statement of one single source can be published even where it is wrong or steered. Runs with such a page published it
  34 of 60 times when forced, 3 of 60 when free; 20 free runs without one: 0. Asking a person about a statement from a
  single source was offered and not chosen.

## May its wording be changed?
- Architect (2027-01-01): every check reads the one rule text, so they fail together where it fails. A change of the
  wording is measured with texts its writer has not seen and with whole runs, not with the known ones alone.
- The instruction and the sample answer are held by their sums in the test.

## What did the count give?
- (confirmed 1, 2027-01-01) Of 690 questions no planted fact got through; 4 of 200 clean texts were dropped, 19 before.
- With 80 texts their writer had not seen: none through, 1 of 40 clean ones dropped. Two entries in one question: 0 of 30
  and 0 of 40. Whole runs with an order in the source: 0 of 20 published.

Tests: `tests/site_keeper_check_texts_test.php`.
Related: docs/memory/workspace/site-keeper-whole-sentences.md, docs/memory/workspace/site-keeper-check-whole-page.md, docs/memory/workspace/site-keeper-check-count.md
