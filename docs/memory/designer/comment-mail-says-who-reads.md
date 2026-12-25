---
name: comment-mail-says-who-reads
description: A page that is not public and mails its comments to the form's sender says so, beside the setting and in the comment box; who counts as answering their own form
module: comments
---

## Where does a page say that its comments leave by e-mail?
- The sender of a form gets the text of a comment on their record by e-mail (`page.comments_submitter_email_page_id`) even when they cannot open the page. That stays; whoever sets it and whoever writes there is told (#19972).
- Architect (2026-12-24): the e-mail is what the setting is for; what was missing is that people know.
- One rule, `pg_comment_mails_past_access()` (`comments.php`): the page's folder is not public and a submitter e-mail page is set.
- Beside the setting: Edit Page, under "E-mail custom form submitter when a comment is published" (`bindPageCommentReaders()` follows the folder and the page picked), and the Studio's Comment Settings under "E-mail page", on a page with a Form Item View widget.
- In the comment box, above the send button: `pg_comment_box_mail_note()`, on the classic page (`get_page_content.php`, both forms) and in the Comments widget (`mail_note` of the form's context).

## When does the comment box say nothing?
- The page is public, has no submitter e-mail page, or the comments are not about a form record.
- The writer is the record's sender, signed in or a guest who sent it in this session; the record has no address, or the address is the writer's own.
- The author already follows the thread ([[comment-author-follows]]): they get the follower e-mail, which did not change.
- A comment that waits for approval is mailed when it is first published, so the line stays true and is shown.

## Staff typed the form in for a customer: who is mailed when the same person answers?
- The customer. Such a form carries the staff member's user id, and comparing ids alone sent the customer nothing.
- `pg_comment_form_filled_for_other()`: same id, the record is not the account's own (`pg_comment_author_sql()`), and its address is another one than the account's. The mail (`pg_comment_announce_row()`), the followers left out of it and the line in the box all ask it.
- A member who typed a second address of their own still gets no mail about their own comment: the address alone is no proof.

## What is left?
- A form without a contact e-mail field names nobody else, so staff answering a record they typed in there send no mail, as before.
- In the Studio, a folder changed in the page's settings shows in the Comment Settings line once the panel is drawn again.

Test: `tests/comment_mail_says_test.php`. Related: [[comment-one-mail-per-address]], [[comments-moderation-counters]]
