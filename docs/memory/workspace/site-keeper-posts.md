---
name: site-keeper-posts
description: The Site keeper's posts over more than one run (site_keeper_posts.php): what the next run is told of its drafts and unlinked articles, the mark "Written with the help of AI."
---

## Why does the next run publish and link, not the one that wrote?
- A new article (`record_new`) is always a draft, and it has its number and address only once it is applied, after the assistant's last word. So `ws_keeper_posts_brief()` tells the duty's next run of its own articles of the last 60 days, ten at most.
- Drafts: the run opens each and proposes its publication, a change of the submission's Status (`form.update.complete`). Where the gate allows not even the proposal (the site's switch for what is harder to take back is off), the run is told to name the drafts to a person in its answer.
- Both wait for a person today, whatever the permission names: a record of a form is words from outside once it is opened (`job-outside-words-mark.md`), the keeper's own draft too (sandbox, confirmed 1, 2026-12-28). Only the duty's switch for that lets them go live by themselves.
- Architect (2026-12-28): that is right for now, a person publishes. Publishing its own draft by itself is a later step, begun only when the owner says so. Its terms: the record's text equals what the writing run stored, proved from the journal's own entry and by no column; it is not published yet; the same keeper and the same revision of the permission; the second check, the quiet hours and the look at its links as for any publishing; an article whose run searched the web still waits.
- Live articles no older text links to: one link in one older article, where it fits. "Live" means the site's content list has it, so an article the hourly index has not read yet waits for the run after.
- One the keeper already proposed something for is not named again, whatever became of that proposal: a "no" is not asked twice.

## Where does the mark stand, and why there?
- A submitted form has no column for it as a product has (`ui/ai-write-marks.md`), so the sentence is the last line of the article itself, in the article's language (one that is neither Turkish nor English: `ws_keeper_mark_language()`): a paragraph in HTML, a line in plain text. It shows in every design and a person may delete it.
- `ws_keeper_marked_fields()` adds it where the change is stored (`ws_change_store_row()`), only to a new article of the keeper's: the longest text of 200 characters or more. The assistant is not asked to write it.
- On by default; `ws_keeper_mark_save()` turns it off (administrators, row `ws_site_keeper_mark` of config_text) for the texts written from then on.

Tests: `tests/site_keeper_posts_test.php`.

Related: docs/memory/workspace/site-keeper-articles.md, docs/memory/workspace/site-keeper-reads.md
