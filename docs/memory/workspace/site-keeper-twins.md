---
name: site-keeper-twins
description: No second article of the Site keeper beside its own draft, proposal or page, nor from the same news addresses; a draft of somebody else stops nothing; which titles a run is told
---

## What stops a second article beside a draft?
- `ws_keeper_own_twin_refused()` in the keeper's gate lays a new article (record or page) against what the keeper wrote and no visitor may find yet (`ws_keeper_own_unseen()`): a proposal that waits, a draft of a record, a page it made, of any duty, the newest 100. Compared as the site's own articles are (`site-content-look.md`), on the words as the run wrote them.
- Before, only published articles were looked at (`site-keeper-articles.md`), so the same article was drafted again by the next run.
- Not counted: what a person dismissed, undid, deleted or put into the Recycle Bin, and what the asking run itself has waiting, as its corrected proposal takes that one's place.
- The refusal names the record by its number; the run's record says "Refused: it wrote on this subject before, and that one waits".

## What stops a second post about the same news (PR #23915)?
- `ws_keeper_source_twin_refused()`: where all addresses under the new article's "Sources" stand under "Sources" of one article the keeper wrote before (published, draft or waiting, the newest 100), it is turned back; the refusal names that record's number and asks to renew it. The titles do not matter.
- Architect (2026-12-31): only an address a feed named as an entry's own counts. One address that is the list's, a listed page's, a site's front page or a research page's, and the rule says nothing: many subjects share it.
- Not counted: a deleted article, one more address than the earlier post has, addresses spread over two earlier posts.
- The earlier post's sources are read as the keeper first wrote them, not as edited since.
- Known limit: a first post that named some other page it read is not seen by this rule. `pg_site_content_look()` (title and text) is unchanged and still looks.
- Known limit: where a feed gives several entries one shared address that is no front page, a later post that names only that address is turned back, though its news is another.

## What of a draft somebody else wrote?
- It stops nothing. The answer of the proposing tool has `draft_there` with its number, and the run is asked to name it for a person. An assistant outside the site, which proposes through the API, is not told it.
- The number alone: a record of a form may be a visitor's.

## Which titles is a run told of what waits?
- Those of articles and pages the keeper wrote in a run that knew no words from outside, as that run wrote them, at most 120 characters (`ws_keeper_waiting_titled()`). Any other is told by its number, and the look above holds for it all the same.
- Rule: a title is a value like any other. A run is told one only where the site knows whose words it holds.

## What was tried?
- Sandbox, stand-in for the model (confirmed 1, 2026-12-28): the same page proposed by the next run was refused and none was made; the same article as a draft, as a waiting proposal, and beside a person's draft; 1 to 3 ms a look.

Tests: `tests/site_keeper_twins_test.php`, `tests/site_keeper_sources_own_address_test.php`.

Related: docs/memory/workspace/site-keeper-articles.md, docs/memory/workspace/site-keeper-waiting.md, docs/memory/workspace/site-keeper-sources-own-address.md
