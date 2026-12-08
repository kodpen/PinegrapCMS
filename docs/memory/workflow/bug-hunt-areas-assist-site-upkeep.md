---
name: bug-hunt-areas-assist-site-upkeep
description: Second bug hunt of the assistant's site upkeep (assist-site-upkeep, 2026-12-08): an assistant's reply or answer now mails and notifies as the panel's does; what read clean, what was left
---

## What was the area?
- Given by the coordinator on 2026-12-08, after the first hunt of the same file (`bug-hunt-areas-assist-upkeep.md`): `includes/workspace/assist_upkeep.php` and `tests/workspace_flow_assist_upkeep_test.php`. Read only: `changes.php`, `assist_list.php`, `add_comment.php`, `edit_comment.php`, the API's comments resource, `product_questions.php`, `not_found_log.php`.

## What did it fix? (test `test_workspace_flow_assist_upkeep_reply_effects`)
- A product question an assistant answered never mailed the asker: `edit_comment.php`'s Answer box and the API's answer route call `pg_product_question_answer_mail()` on a first answer, the assistant's write did not.
- A reply an assistant wrote under a comment mailed nobody and was not sent back to a Fediverse comment: `add_comment.php` mails the page's watchers and the form record's submitter (not about their own reply), ends the scheduled comments set to be cancelled by a new comment, and calls `pg_ap_reply_send()`.
- Now `ws_assist_up_reply_effects()` (pure) names what follows a write: `asker_mail` for a question's `added` answer; `cancel_scheduled`, `submitter`, `watchers`, `fediverse` for an inserted reply; nothing for an undo. `ws_assist_up_reply_follow()` carries it out.

## What read clean?
- The three sources and their folder conditions (Recycle Bin folders are left out by `ws_assist_sources()`), the filters' SQL against the API's schedule test, the SEO bits against `seo.php`, the 404 source's name match (the router's `=` under the column's collation), the redirect check and step, the rights, the card and drawer words.

## What was left?
- "Unanswered" still lists replies, staff's included, and an assistant's own replies: which replies count as answered stays a product question (the first hunt left it too).
- "Addresses not found" leaves out an address whose short link is in the Recycle Bin or lost its page, though it still answers 404: the 404 screen names that link as the one to edit.
- A page fixed for SEO stays in "Pages with SEO problems" until the SEO check runs again: `seo_flags` is the check's, not the write's.
