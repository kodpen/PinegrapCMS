---
name: comments-watcher-mail
description: Who gets the watcher e-mail about a new comment: only watchers who may open the page now, each address once, never the comment's own writer, on every path that publishes it
---

## When is the watcher e-mail sent?
- `send_comment_email_to_watchers()` (`includes/fn/mail.php`) mails the thread's watchers (`page_id`, `item_type`, `item_id`) when the page has a watcher e-mail page and the comment is published: `add_comment.php` on a post that publishes at once, `edit_comment.php` when a moderator publishes, `job.php` on a scheduled publish, the API and `submit_order.php`.
- `add_comment.php` adds the writer as a watcher only after it sends, so a first post never reached them; later posts and a moderator's publish did.

## Who gets it?
- `pg_comment_watcher_addresses($watchers, $writer_user_id, $writer_email)` (`includes/fn/comments.php`, pure) chooses the addresses. A watcher connected to a user gets it at the user's e-mail, any other watcher at its own address. Each address gets it once, compared without case; a row without an address is skipped.
- The writer is `comments.created_user_id`, joined to `user` for their e-mail. Their user's watcher row is left out, and so is any row carrying their address. A guest's comment (0) has no user, so every watcher gets it.
- Only a watcher who may open the page as a visitor right now gets it: `pg_comment_watchers_with_access($watchers, $page_public, $can_view)` (`includes/fn/comments.php`, pure but for the callable) runs before the address list.
- On a public page every watcher gets it; on a page whose folder needs a login, guest choice, membership or private access only a watcher tied to a user who holds that access now; a bare address (no user) gets nothing there. Page threads, form record comments and product reviews all pass through it.
- `pg_comment_watcher_can_view($folder_id, $user_id)` asks `pg_folder_view_access()` (`includes/authentication.php`), the rule `check_view_access()` applies to the request's visitor, for the watcher's user: a disabled account opens nothing, membership counts until its expiry date.
- A form record's thread (`submitted_form`) on a page with a record view sends no watcher mail while that view would answer the record with 404: `pg_comment_watcher_record_live($item_type, $record_state)` (pure) over `pg_comment_record_view_state($page_id, $item_id)` (`pg_sw_record_filter_state()`, no e-mail bypass). A page without a record view (a legacy form item view page) sends as before.
- Why: the e-mail page draws the record by id past the record view's filters ([[record-view-filters]] e-mail bypass), so a watcher who may open the page got a mail showing a draft. Fixed in #15370; the submitter mail and the staff mails keep the bypass.
- The watch row is never deleted and nothing is logged or told for a skipped watcher: when access comes back, the mails go again.
- Architect (2026-12-13): a watcher who lost access getting the comment's text by mail is an access leak, not a product choice; the mail follows the page's own view access.
- Architect (2026-12-13): a watcher gets no e-mail for a record whose page would answer 404 to the watcher; the sender's own mail and the staff mails keep the record view's e-mail bypass.
- Before #1668 a member watching a thread was mailed about their own comment. The submitter e-mail already left the writer out (`pg_comment_submitter_mail_due()`, [[comments-moderation-counters]]).

## How is it checked?
- `tests/comment_watcher_mail_test.php`: the pure list, the access filter (taken access: no mail; held access: mail; public page: mail), the record check (live: mail; hidden, closed, failed: no mail), and the sender's query and loop.
- `tests/comments_widget_email_test.php` freezes the function's text without the widget branch (sha1 and length); a change on purpose updates both values in the same commit.
- No running instance: unit and source tests only.
