---
name: comment-one-mail-per-address
description: One comment puts one e-mail to an address, whatever roles it has: administrator before asker, submitter and follower; what approval and a scheduled publish still send, and to whom (#19483)
module: comments, comment_announce
---

## Who gets which e-mail about a comment?
- An address gets one e-mail about one comment. With several roles it gets the one that carries the most to do: the page's administrators (it has the moderation links), then the asker of a product question, then the record's submitter, then the followers.
- `pg_comment_mail_recipients($lists, $writer)` (`includes/fn/comments.php`, pure) takes the lists by role and gives who gets which. Addresses are compared without case and outer spaces.
- The comment's writer is in no list. The one exception is the administrators' e-mail about a comment that waits: it carries the link that publishes it ([[staff-answer-site-name]]).
- Before, a site owner who is both the page's comment administrator and the record's submitter got two e-mails at the same moment (#19483).

## Who asks it?
- `pg_comment_announce()` ([[comment-announced-once]]) for the submitter and the followers. `add_comment.php` hands it the administrators it has just written to (`told`); a path that writes to no administrator, a reply made in the Workspace, hands it an empty list.
- `pg_product_question_answer_mail()` for the asker.

## What happens when a comment is approved or published later?
- Nobody hears of it twice: the administrators heard of it when it was written, so approval writes to the submitter and the followers who are not among them.
- The same holds for a scheduled comment: the general job writes to the administrators only when nobody told them before. Before, they got "scheduled to be published on" and then a second e-mail on the day.
- Who heard of it is worked out from the page's settings and the record (`pg_comment_admin_list()`), not stored: an administrator added between the writing and the approval counts as told.
- An imported comment (`import_items`) told no administrator, so all roles are written to when it is approved. One from the Fediverse told the page's own address only.

## How is it checked?
- `tests/comment_one_mail_test.php`: the table of cases, and that each path hands over who it told.

Related: [[comments-watcher-mail]], [[comment-admin-notification]], [[scheduled-comment-claim]]
