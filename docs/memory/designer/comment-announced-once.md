---
name: comment-announced-once
description: A comment is announced to its topic's author and followers once: comments.announced_timestamp, pg_comment_announce() that every publishing path calls, what a cut run leaves, what stamps without a mail
module: comment_announce
---

## When are the topic's author and the followers mailed?
- Once, when a comment is first published. Hiding it (Edit Comment, the Comments list, the API, a Workspace change) and showing it again mails nobody; nor does its writer's edit that a page holds for approval again.
- Owner (2026-12-24): the comment gets an "announced" stamp (poll 441, #19360), because every change from hidden to published counted as the first one and all followers got the e-mail again.
- `comments.announced_timestamp` (2026.11.0): 0 is not announced yet. No index.

## Which function decides?
- `pg_comment_announce($id)` (`includes/fn/comment_announce.php`), called by every path that publishes: `add_comment.php`, `pg_comment_form_after_save()`, `POST /comments/{id}`, `job.php`, a Fediverse reply, an order's comment, a Workspace change. Nothing else calls `send_comment_email_to_watchers()` or `send_comment_email_to_custom_form_submitter()`; a test scans for it.
- It reads from the page who is due (`pg_comment_announce_targets()`): the author unless they wrote it, the followers when the page has their e-mail. A comment nobody is due for is stamped too, so an e-mail page set later does not announce old comments.
- The stamp is asked and taken in one UPDATE (`pg_comment_announce_claim_sql()`): of saves at the same moment one mails.
- `skip_submitter`: `add_comment.php` knows by the session that a guest wrote under their own record.
- The API's dry run asks `pg_comment_announce_would_mail()` (`emails`).

## What happens when a run is cut?
- The two e-mail functions hand their messages to `pg_comment_announce_mail()`; all queue rows (`mail_outbox`) and then the stamp are written in one transaction. A cut leaves everything or nothing, never half of the followers.
- Nothing written: the general job (`pg_comment_announce_missed()`, part `comment_announcements`) announces a published comment without a stamp, untouched for ten minutes and at most a day old. It takes the stamp first, so a comment whose drawing ends the process is tried once more only. It waits while an upgrade is pending.
- No scheduled job on the site: the rows are written, then sent in the same request, each deleted when sent. After a cut the rest stays on the mail queue screen, for Run now or the first job.
- A `comments` table still on MyISAM cannot roll the stamp back; that is why the rows are written before it.

## Which paths stamp without a mail?
- An imported comment (`write_comment.php`) and a staff answer from the Answer box (`pg_product_question_answer_save()`), with the row; a copied page's comments keep the original's stamp (`pg_comment_copy_columns()`). One still waiting for approval keeps 0.
- A new path that publishes must call the function or write the stamp, or the general job announces its comment.
- A reply to a form submission has no page: never announced, its stamp stays 0.
- The Recycle Bin holds pages, not comments, so a restored page's comments keep their stamps.

## What about a site before the upgrade?
- Files land first: without the column (`pg_comment_announce_ready()`) a publish mails as it did before, each time, and nothing stamps or sweeps.

## What does the upgrade step do?
- Every published comment takes its writing time (1 when it has none), in slices of 5,000 rows, only where the stamp is 0, so a rerun changes nothing and a cut run goes on.
- A comment hidden before the update cannot be told from one that waits: shown again, it is announced once more.

## What is not covered?
- The administrators' e-mail; who got it gets no other ([[comment-one-mail-per-address]]). The asker's e-mail about a product question goes by its own rule ([[product-questions-output]]).

Related: docs/memory/designer/comments-watcher-mail.md, docs/memory/platform/scheduled-comment-claim.md, docs/memory/data/comments-table.md
