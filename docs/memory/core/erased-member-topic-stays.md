---
name: erased-member-topic-stays
description: Erasing a member keeps the submission other people answered on a public page: when it stays, what is replaced, which copies go, the screens' numbers, the retention rule (#19361)
module: privacy, privacy_retention, privacy_kept_threads
---

## What happens to a topic the erased member opened and others answered?
- Architect (2026-12-24): it stays with the answers of the other people; its texts, files and sender are replaced, as the member's own comments lose their name. Before, the topic was deleted and everybody's answers went off the site.
- Any other submission is deleted with its thread, as before. Deleting a submission by hand is not changed ([[submitted-form-delete-thread]]).

## When does it stay?
- `pg_privacy_kept_threads()` (`includes/fn/privacy_kept_threads.php`): a published comment of somebody else on a page whose threads are public (`pg_comment_thread_page()`: not a private folder, not the recycle bin, not a record view or classic page only the sender opens) and whose record view shows the record now.
- A private conversation, a hidden record and a thread of held answers only go. The person's own comments never count.
- Scope lists: `form_ids` is every submission of the person (with the records its Record rows fields list), split into `gone_form_ids` (entries `form_data`, `forms`) and `kept_form_ids` (entry `kept_forms`).

## What is replaced?
- `pg_privacy_kept_answers()` (pure): the Title field reads "Text removed", the main text "This text has been removed. The answers below it stay.", in the site's language; every other typed answer and upload is emptied.
- Kept so the record stays in its lists: a choice of the form's own list not tied to the contact, a link to another record, a date or number the record view filters by.
- `forms`: account, contact, IP, referrer, tracking codes, quiz score and the address name made from the title. `?r=<code>` still opens it; an old pretty address answers 404, as keeping it would keep the title.
- Files, signatures, History, earlier addresses, SEO rows, bell rows and the Data table rows a flow added go, as with a deleted one.

## Which copies go too?
- `pg_privacy_forget_copies()`, for kept and deleted ones: the search row (blanked for a kept one, so the hourly run reads it again: that run only refreshes rows that exist), the search text of pages that list it, its strings in the translation store, the Fediverse log bodies and waiting deliveries (the next sweep sends an Update or a Delete).
- The comments step clears the name in the bell rows and in the search rows. Drawn pages are marked for the page cache.
- Not reached: the Site Log, e-mails already written to other people, a name somebody typed in their own answer.

## What do the screens say?
- Personal data erasure and an erasure request's Answer tab: `pg_privacy_thread_notes()`, how many submissions stay with how many answers of others, and how many answers go. The request's answer text names them apart from what the law keeps.
- Coming bookings the erasure cancels are listed (`commerce/booking-retention.md`).

## The form submissions rule?
- The same split and entries; at a later pass a kept submission is left alone once nothing of its sender is in it (`pg_privacy_kept_owes()`).

Tests: `tests/privacy_kept_threads_test.php`, `tests/privacy_erase_test.php`.

Related: [[personal-data-erasure]], [[privacy-retention-rules]], [[comment-author-follows]]
