---
name: site-keeper-twins
description: No second article of the Site keeper beside its own draft, proposal or page (site_keeper_twins.php); a draft of somebody else is named and stops nothing; which titles a run is told
---

## What stops a second article beside a draft?
- `ws_keeper_own_twin_refused()` in the keeper's gate lays a new article (record or page) against what the keeper wrote and no visitor may find yet (`ws_keeper_own_unseen()`): a proposal that waits, a draft of a record, a page it made, of any duty, the newest 100. Compared as the site's own articles are (`site-content-look.md`), on the words as the run wrote them.
- Before, only published articles were looked at (`site-keeper-articles.md`), so the same article was drafted again by the next run.
- Not counted: what a person dismissed, undid, deleted or put into the Recycle Bin, and what the asking run itself has waiting, as its corrected proposal takes that one's place.
- The refusal names the record by its number; the run's record says "Refused: it wrote on this subject before, and that one waits".

## What of a draft somebody else wrote?
- It stops nothing. The answer of the proposing tool has `draft_there` with its number, and the run is asked to name it for a person. An assistant outside the site, which proposes through the API, is not told it.
- The number alone: a record of a form may be a visitor's.

## Which titles is a run told of what waits?
- Those of articles and pages the keeper wrote in a run that knew no words from outside, as that run wrote them, at most 120 characters (`ws_keeper_waiting_titled()`). Any other is told by its number, and the look above holds for it all the same.
- Rule: a title is a value like any other. A run is told one only where the site knows whose words it holds.

## What was tried?
- Sandbox, stand-in for the model (confirmed 1, 2026-12-28): the same page proposed by the next run was refused and none was made; the same article as a draft, as a waiting proposal, and beside a person's draft; 1 to 3 ms a look.

Tests: `tests/site_keeper_twins_test.php`.

Related: docs/memory/workspace/site-keeper-articles.md, docs/memory/workspace/site-keeper-waiting.md
