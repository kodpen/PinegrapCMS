---
name: user-delete-shown-records
description: How the question before a user is deleted counts the person's submitted form records the site still shows, where its link goes, shown_records in the API (#20400)
module: user_shown_records
---

## What was missing?
- An ad, a directory entry or a review stayed on the site after its sender's account was deleted, and no question said so. The decision: `user-delete-question.md`.

## Which records count (`pg_user_shown_records()`)?
- The person's, by the rule of the personal data export (`submission-sent-over-ipv6.md`): the record's contact decides, without one the account that sent it. What staff entered in the panel for others, or the site's own blog posts, are not the staff member's.
- What a visitor who is not signed in can open now: complete, on a record view open to everyone, by its filters (`pg_reference_views()`, `pg_reference_shown_sql()`, `designer/reference-choices-for-visitors.md`). A form with no such view counts none; a record only a list prints has no page and is left out.
- Only forms the Submitted Forms list shows the person asked (`pg_submitted_form_list_access()`).
- Before disabling nothing is said: the records stay as they are and the account can be enabled again.

## Where does the link go?
- One person only; several get one total without a link. One record: its own screen. More: the list's advanced filters by user name, else by contact name, given only when the list's own query then holds all of them and nobody else's ("ali" also finds "alice"). No such filter, no link.
- Not the address's `query`: nothing on the list shows or clears it, and it stays for the session.
- Who may not open Submitted Forms gets the sentence alone.

## And when they cannot be counted?
- `null`: the question is asked without the sentence. The API's `shown_records` is null then, and for a key without `forms:read`.

## What does it cost?
- `forms` has no index by person: one read of the table, 27 ms at 200,000 records; grouped by `page_id + 0`, as by the index it took 122 ms. Only somebody with records pays more (60 to 130 ms).

Tests: `tests/user_shown_records_test.php`.

Related: docs/memory/core/user-delete-question.md, docs/memory/core/submission-sent-over-ipv6.md
