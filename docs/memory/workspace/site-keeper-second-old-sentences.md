---
name: site-keeper-second-old-sentences
description: Site keeper: the second check asks no source for the sentences a live article already had before the change (site_keeper_second_stood.php), how code finds them, and what counts as new
---

## Why are old sentences told apart?
- A duty that may change texts after outside news adds to an article a person wrote. The check asks a source for every sentence, and a person's own has none: a clean piece of news added to a short article was applied 0 times of 10 (confirmed 1, 2026-12-31).
- Code compares the two texts.

## For which changes?
- An update of a record's answers and nothing beside them, where the record is an article visitors can open now (`ws_keeper_look_address()`), still holds the answers the change was made against, and was written on by nobody since the run's first job began (`ws_keeper_stood_on_site()`).
- Architect (2027-01-01): the text before is only what stood on the site before the run began, never a draft of the run that waits or was sent back; a sentence is the same as a whole, space aside; code compares, not the model.
- Never a new article, a publication, a comment, a submission, a page or a product: what the check is handed for those is the same as without this, sign for sign.
- Only the fields with the role summary or text. Where the title changes too, every sentence is new.

## Which sentence is old?
- One that is the same as a whole, tags and words letter for letter, in the same order and under the same headings (`ws_keeper_stood_units()`, `ws_keeper_stood_sentences()`).
- Where the end of a sentence is not sure (an abbreviation, a short number, a small letter or a short number next, a tag, quotation or brackets over it, no end sign), the whole paragraph is the unit: touched, it is new (`ws_keeper_stood_apart()`). Four digits or more ("in 2019.", "2019'da …") end and begin one. A heading is always one unit.
- Architect (2027-01-01): an old sentence right after a new one in its paragraph, or first in the paragraph after a new one, is new (`ws_keeper_stood_after_new()`): without it news before "They were fined in 2019." was applied 6 and 10 times of 10 (confirmed 1, 2027-01-01). News on top, before a heading, at the end of a paragraph or of the text leaves all old ones old. Known limit: news on top of an article whose first sentence begins with a pronoun.
- New as well: one whose neighbour right before it was removed or altered, a moved one, one that also stands in anything new, one past the first 300 (`WS_KEEPER_STOOD_MOST`), and all of a text whose tags do not fit.

## What is the check told?
- The item lists them under `WS_KEEPER_STOOD_KEY`, with one rule that is sent only then: no source is asked of these, everything else about them is judged as always, a new sentence is never suitable because it stands beside old ones, and an old one a new sentence turns is new.
- An item that would be too long with the list goes without it.
- A run whose duty may change records by itself is told to put what it adds on top, at the end of a paragraph or of the article (`ws_keeper_stood_writer()`, in `ws_keeper_wake_brief()`).
- The added text of the call lists only those that stand in its own piece.

## Does code let a refusal go?
- Never. Architect (2027-01-01): code does not turn the check's refusal into "suitable"; only the check's own open yes writes. A refusal that names old sentences alone waits for a person; the kind carries no weight here (`site-keeper-second-try.md`).
- Architect (2027-01-01): if the count shows that the list alone does not carry clean news, the same question is asked once more, at most once. Not built.

## What still waits for a person?
- News put between two old sentences or paragraphs, or into a paragraph that cannot be split, where the check asks a source for an old one.
- Words of a page (`page_text`): not covered.

Tests: `tests/site_keeper_second_stood_test.php`.
Related: docs/memory/workspace/site-keeper-second.md, docs/memory/workspace/site-keeper-second-control.md, docs/memory/workspace/site-keeper-second-try.md
