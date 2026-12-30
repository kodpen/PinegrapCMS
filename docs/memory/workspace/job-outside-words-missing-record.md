---
name: job-outside-words-missing-record
description: A read by a number no record has does not mark an assistant's job as knowing outside words (ws_outside_words_missing): what is asked, what still marks, what the answer says of a collection's number
---

## When does a read by number leave the mark off?
- Architect (2026-12-30): a record that does not exist holds no words; the job is marked only when words from outside really reached it. Whenever they did, or the site cannot tell, the mark is set as before.
- `ws_outside_words_missing()` counts the record's row: `read_record` of `form`, `order`, `contact` and `comment`, `read_module` of `form_submissions`. Only a count that came back as 0 is "missing"; no answer of the database marks. Any other kind or tool marks as before.
- A missing record is never read afterwards: `ws_assist_tool_run()` and `ws_assist_reading_run()` answer the refusal themselves once the gate let the read through, so a row written in between reaches nobody without the mark.

## What still marks?
- A record that exists, whoever may open it and whatever the read answers.
- A form record whose form's page is in the Recycle Bin: its row is there and both tools still read it whole. A record deleted for good has no row and is missing.

## What is said of a collection's number?
- First the sentence a record the person may not see is answered with, so the answer does not tell whether a record exists.
- `find_post_homes` and a duty's `scope.records.forms` name a collection by the page its form stands on. A model took that number for a record's; the run lost its right to publish and the card named a form record nobody can open (#23676).
- The answer now says that the number is a collection's (or a plain form's) and that its records are read with `read_posts` (collections and the blog form) or `search_records` of type form. A form in the Recycle Bin is not named, and a job whose person may read no form records is told only the first sentence.

Tests: `tests/workspace_outside_words_test.php`, `tests/site_keeper_after_web_test.php`, `tests/workspace_assist_reading_test.php`.

Related: docs/memory/workspace/job-outside-words-mark.md, docs/memory/workspace/site-keeper-after-web-reads.md
