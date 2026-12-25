---
name: comment-author-follows
description: The author of a public thread is an ordinary follower and can stop its e-mails; the submitter e-mail is for private conversations; how older topics were moved over, one mail for one answer (#19362)
module: comments, widgets_comments
---

## Who tells the author of a topic about an answer?
- Architect (2026-12-24): on a public thread the author becomes a follower when the topic is sent and stops like everybody else ("Stop following this topic"). A private conversation keeps the submitter e-mail. Before, the author got every answer by the submitter e-mail and had no way to stop it.
- Only where the page has both e-mail pages set: a page without the submitter e-mail told the author nothing and still does. The author now gets the followers' e-mail with its subject.
- What a public thread is: `pg_comment_thread_page()` ([[erased-member-topic-stays]]).

## Who counts as the author?
- `pg_comment_author_sql()`: an account that sent the record for itself: the record names the account's own contact, or no contact and a visitor address. A guest's record, one filled in for somebody else and one entered in the panel keep the submitter e-mail.

- No row for an account that is gone or disabled, or whose person turned e-mails off (contact `opt_in` 0 with an e-mail refusal in the consent log; 0 alone may mean nobody asked). They get no submitter e-mail either and may choose Follow themselves.

## How do topics from before, or sent another way, get there?
- `pg_comment_author_follow_sync()` makes all authors of a page's records followers in one statement; `config_text` `comment_author_follow` holds, for each page, the record id up to which that was done. A row missing below it was taken away by its author and is never written again.
- It runs when a record is sent (`pg_comment_author_follow_sent()`, `custom_form.php`), when a signed-in visitor opens a thread (a robot's visit writes nothing) and before a comment is mailed. A record above the mark still sends the submitter e-mail, so no answer goes untold. A lock keeps two visits from writing twice; once done it is one small read.

## Why is one answer never mailed twice?
- `send_comment_email_to_custom_form_submitter()` ends early for an author who follows (`pg_comment_author_follows()`); `send_comment_email_to_watchers()` leaves out the address the submitter e-mail goes to (`pg_comment_watchers_without()`), so a submitter who was also added as a watcher gets one.
- The gates sit inside the two mail functions, so every path that announces a comment keeps them.

## What follows from it?
- The author's own topics are in "Topics you follow" (Forum) and "Saved Posts" (Social) as well, while they follow.
- An author without a contact who writes over IPv6 has no stored address (`forms.ip_address` is IPv4 only) and keeps the submitter e-mail; why the account does not decide here as in the erasure: `core/submission-sent-over-ipv6.md`.

Tests: `tests/comment_author_follow_test.php`.

Related: [[comments-watcher-mail]], [[comments-widget-watch-staff]]
