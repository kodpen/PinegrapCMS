---
name: site-keeper-posts
description: The Site keeper's posts over more than one run (site_keeper_posts.php): what the next run is told of its drafts and unlinked articles, the mark "Written with the help of AI."
---

## Why does the next run publish and link, not the one that wrote?
- A new article (`record_new`) is always a draft, and it has its number and address only once it is applied, after the assistant's last word. The site wakes the duty once for it within the hour (`site-keeper-article-wake.md`). Beside that `ws_keeper_posts_brief()` tells the duty's next run of its own articles of the last 60 days, ten at most.
- Drafts: the run opens each and proposes its publication, a change of the submission's Status (`form.update.complete`). Where the gate allows not even the proposal (no collection is named and the site's switch for what is harder to take back is off), the run is told to name the drafts to a person in its answer.
- The publication goes on by itself only for the keeper's own untouched draft (`site-keeper-own-draft.md`); the link always waits for a person, as an older post is words from outside once it is opened.
- Live articles no older text links to: one link in one older article, where it fits. "Live" means the site's content list has it, so an article on ticked classic pages that the hourly index has not read yet waits for the run after.
- Live articles that lack a language the permission lets it write: `site-keeper-languages.md`.
- One the keeper already proposed something for is not named again, whatever became of that proposal: a "no" is not asked twice.

## Where does the mark stand, and why there?
- A submitted form has no column for it as a product has (`ui/ai-write-marks.md`), so the sentence is the last line of the article itself, in the article's language (one that is neither Turkish nor English: `ws_keeper_mark_language()`): a paragraph in HTML, a line in plain text. It shows in every design and a person may delete it.
- `ws_keeper_marked_fields()` adds it where the change is stored (`ws_change_store_row()`), only to a new article of the keeper's: the longest text of 200 characters or more. The assistant is not asked to write it.
- On by default; `ws_keeper_mark_save()` turns it off (administrators, row `ws_site_keeper_mark` of config_text) for the texts written from then on.

## Why does the second check not read the mark?
- No source holds the site's own sentence, so the check named it a claim without a source and a clean article waited for a person. `ws_keeper_unmarked_changes()` takes it out of what both questions of the check read: a new article or page, its publication, and a change to an article that carried it before. What is stored, the card and the marks a yes is kept with (made from the stored rows) stay as they are.
- `ws_keeper_unmarked_texts()` takes it off only where `ws_keeper_marked_texts()` would put it back letter for letter. Any other sentence about AI, or this one at another place or with a word more, is weighed like every other. It does not ask whether the mark is on now.
- A change that brings the line to an older article, or takes it away, is shown with it.

Tests: `tests/site_keeper_posts_test.php`, `tests/site_keeper_second_own_line_test.php`.

Related: docs/memory/workspace/site-keeper-articles.md, docs/memory/workspace/site-keeper-reads.md
