---
name: flow-ready-setups-third-hunt
description: Third bug hunt of the ready flows: data table rows, translations, blog upkeep, calendar, waits over a clock change, flows changed under a waiting run; fixed, clean, left
---

## What was walked?
- On a sandbox with a stand-in for the model, what [[flow-ready-setups-second-hunt]] and [[flow-assist-abilities-hunt]] left: `form_rows` with a data table, `assist_translations` (posts and pages), `assist_translate_announce`, `assist_blog_upkeep`, `content_calendar`, `post_digest`.
- A wait over the clock change and over the new year; a flow edited, paused and deleted with runs waiting; a column, a table, a form and a page deleted later.
- An assistant that opens tasks from a received mail, by schedule and from another flow; drafted posts; a right lost while a job runs and between proposing and approving.

## What was fixed?
- Approving one record's translation made every other waiting one stale when they share a text (a category, a menu's word): [[workspace-flows-assist-translations]].
- "Translate and announce a new post" translated and announced the whole archive: [[workspace-flows-assist-new-records]].
- A list of records with a missing translation came back empty until somebody had opened the translation screen: [[workspace-flows-assist-texts-collected]].

## What read clean?
- A wait set by hour keeps its hour over the clock change; one of days goes over the new year right. A waiting run follows the version it started with; a paused flow's runs go on as [[workspace-flows-versions]] says.
- A record's form or a data table deleted later: the run fails and says what is gone; its owner is told.
- An owner whose role was taken, or an account disabled, in the middle of a list: the rest is not written. A person approving after losing one folder of two applies what they may and is told "left for others to decide".
- A mail's subject reaches the model as data; a wrong home, a script tag and a box that would publish are refused in a drafted post.
- Read: `assist_making_server.php`, `assist_picture_file.php`, `assist_picture_card.php`, `assist_readers.php`, `assist_told.php`, `assist_list.php`, most of `assist_second.php`. A bulk change has no Undo by design.

## What was left?
- A job that only drafts posts hands the next box an empty report and count 0: what it made shows on the card alone.
- "The table has no column 8." names a deleted column by its number (`steps.php`).
- `content_calendar` drafts the same posts every week once the column "Draft" is deleted from its table.
- Not walked: a drawn picture in a drafted post (the sandbox has no Imagick), a list whose page lies in the Recycle Bin, the API walk (the API hunts' area).

## How is it tried again?
- Tests: `tests/workspace_assist_translation_hunt_test.php` and the tests named in the three files above.

Related: docs/memory/workspace/flow-ready-setups-hunt.md, docs/memory/workspace/workspace-flows-start-gone.md
