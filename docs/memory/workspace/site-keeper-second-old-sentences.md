---
name: site-keeper-second-old-sentences
description: Site keeper: the second check asks no source for the sentences a live article already had before the change (site_keeper_second_stood.php), how code finds them, and what counts as new
---

## Why are old sentences told apart?
- A duty that may change texts after outside news adds to an article a person wrote. The check asks a source for every sentence, and a person's own has none: a clean piece of news added to a short article was applied 0 times of 10 (confirmed 1, 2026-12-31).
- Code compares the two texts. A rule alone would leave it to the model to say what was there before.

## For which changes?
- An update of a record's answers and nothing beside them, where the record is an article visitors can open now (`ws_keeper_look_address()`), still holds the answers the change was made against, and was written on by nobody since the run's first job began (`ws_keeper_stood_on_site()`).
- Architect (2027-01-01): the text before is only what stood on the site before the run began, never a draft of the run that waits or was sent back; a sentence is the same as a whole, space aside; code compares, not the model.
- Never a new article, a publication, a comment, a submission, a page or a product: what the check is handed for those is the same as without this, sign for sign.
- Only the fields with the role summary or text. Where the title changes too, every sentence is new.

## Which sentence is old?
- One that is the same as a whole, tags and words letter for letter, in the same order and under the same headings (`ws_keeper_stood_units()`, `ws_keeper_stood_sentences()`). Wherever the news goes, on top, into a paragraph or at the end, the other sentences stay old.
- Where the end of a sentence is not sure (an abbreviation, a number with a full stop, a small letter or a number next, a tag, quotation or brackets over it, a line without an end sign), the whole paragraph is the unit: touched, it is new (`ws_keeper_stood_apart()`). A heading is always one unit.
- New as well: a sentence whose neighbour right before it was removed or altered (news put in between leaves it old), a moved one, one that also stands in anything new, one past the first 300 (`WS_KEEPER_STOOD_MOST`), and all of a text whose tags do not fit.

## What is the check told?
- The item lists them under `WS_KEEPER_STOOD_KEY`, with one rule that is sent only then: no source is asked of these, everything else about them is judged as always, a new sentence is never suitable because it stands beside old ones, and an old one is new where a new sentence changes whom or what it speaks of.
- They all stand in the new text it reads anyway; what was there before is still left out. An item that would be too long with the list goes without it.
- The added text of the call lists only those that stand in its own piece.

## Does code let a refusal go?
- Never. Architect (2027-01-01): code does not turn the check's refusal into "suitable"; only the check's own open yes writes. The list and its rule only change the question, so a refusal that names old sentences alone waits for a person, and the kind carries no weight here (`site-keeper-second-try.md`).
- Architect (2027-01-01): if the count shows that the list alone does not carry clean news, the same question is asked once more, at most once. Not built.
- A new paragraph that turns what old ones say is weighed as new text; there is no rule of its own for it.

## What still waits for a person?
- News written into an old paragraph whose sentences cannot be told apart, where the check asks a source for an old one.
- Words of a page (`page_text`): not covered.

Tests: `tests/site_keeper_second_stood_test.php`.
Related: docs/memory/workspace/site-keeper-second.md, docs/memory/workspace/site-keeper-second-control.md, docs/memory/workspace/site-keeper-second-try.md
