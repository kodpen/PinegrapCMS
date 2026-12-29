---
name: site-keeper-own-draft
description: When the Site keeper publishes a draft it wrote itself without a person (site_keeper_own_draft.php): the proof from the journal's entry, what makes it wait, what was tried
---

## When does a draft go live by itself?
- Owner (2026-12-28): the keeper publishes its own draft. The terms are the architect's: a record of a form that an earlier run of the same duty made, under the permission that stands now, from a run that knew no words from outside; not published yet; changed by nobody since. The permission names `form.update.complete`; with a collection named beside it the site's "Jobs that cannot be undone" is not asked (`site-keeper-gate.md`).
- Its publication alone (`complete`). A mended text, or text and publication in one change, waits for a person.

## How is it proved, with no column?
- `ws_keeper_own_draft()`: exactly one journal row made the record, applied by the run itself, with its mark (`snapshot.keeper`: job, revision, `wrote`). `wrote.rows` is a mark of every raw row of the record (`ws_keeper_own_rows()`): an answer read back is only the first row of its field, and a second row went live in a try before that mark was there.
- The record's two times are equal and its last writer is the keeper; no other journal row and no comment stands on it; the writing job's row still says that it read nothing from outside. Anything missing means no.
- A draft written before the mark was kept, or by a keeper that was removed, waits.

## Where is it asked?
- As the record is opened (`ws_keeper_own_opened()`, in `ws_assist_tool_run()`): the job keeps its number (`keeper_own`) in place of the mark for words from outside. Whatever else it reads still sets that mark.
- Before the write and once more right at it (`ws_keeper_own_held()`, called by `ws_keeper_held_more()`). The other checks there hold as for any publishing.
- The mend of what the run has just published goes on too (`ws_keeper_look_mend_is()`): without it a post published in a later run than its draft could not be mended, was taken back and its duty paused (#22945).
- The duty's switch for words from outside is as it was.

## What was tried?
- On a sandbox (confirmed 1, 2026-12-28), 15 cases: the untouched draft went live. One letter changed, saved by a person, a new revision, another keeper, changed or opened by another duty, a visitor's text put in, a comment under it, mended and published at once, a comment read beside it, written after a web page: each a proposal. Published already: nothing. The right off: refused, not even proposed. The site's switch off: published in the named collection, everything else refused.

## What is open?
- A run that looks at `site_content`, `read_posts` or `find_post_homes` before it writes keeps its right while only staff or the keeper wrote what it was given (`site-keeper-site-text.md`).
- A draft written from listed web sources is published by a later run of a duty that has the right "Publishes after reading the web" (`ws_keeper_own_web_draft()`, `site-keeper-after-web.md`). Opening it marks the run as one that knows words from outside (`own_web`), so it does no more by itself than that right's list.
- A page is not covered: the proof is for a record of a form. Who made a record is asked of `ws_keeper_own_mark()` alone.

Tests: `tests/site_keeper_own_draft_test.php`.
Related: docs/memory/workspace/site-keeper-posts.md, docs/memory/workspace/job-outside-words-mark.md
