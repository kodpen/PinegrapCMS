---
name: application-review-repeats
description: A person who applied twice to one programme: the mark on the Applications and Decisions tabs, who counts as the same person, the notice before both decision e-mails go
module: application_repeats
---

## What does the mark say?
- On the Applications and the Decisions tab an entry whose submitter has other entries in the programme, in any round or category, carries a button with their number. It opens the list: each other entry's code, linked, and its state (waiting, accepted, rejected, waitlisted, declined).
- Code: `includes/fn/application_repeats.php`; tests: `tests/application_repeats_test.php`. The button names what is shared (address, account, contact, or several of them), the line under it the others' states; the list shows ten and says how many more.
- It says what was found and calls nothing a mistake: a school or an office may share one address. Nothing is refused, hidden or deleted. A programme has no setting for several entries of one person, so the words are the same everywhere.
- Before, a person with two entries got a refusal and an acceptance, and nobody saw it until both e-mails were out (#19081 found it).

## Who counts as the same person?
- The same e-mail address (letter case and spaces do not count), the same account, or the same contact.
- A staff account (role above User, or "Manage forms") and its own contact count for nothing: an entry typed in on Add Submitted Form or imported stores the account of the person who typed it.
- Each entry names the entries it shares one of the three with, not the entries of those entries.
- An entry corrected through its link, or set to Incomplete and completed again, is the same row and counts once. A deleted submission takes its entry with it; submissions have no Recycle Bin.

## What does the send drawer say?
- "Send the decision e-mails" names how many addresses would have both an acceptance and a refusal, an e-mail already sent counted, with the entries. Send still works.
- It goes by where the e-mail goes, so a staff member's own address on entries they typed in is named too.

## What does it cost?
- `pg_application_repeat_rows()` reads a programme's entries and addresses in one query; the send queue uses it too, in place of one to three queries an e-mail. `pg_application_submitter_address()` must keep the order of `get_submitter_email_address()`.
- `pg_application_repeats()` counts by group sizes, never entry against entry: 20,000 entries take under a second.

## Who does not see it?
- Reviewers and outside jurors: their pages do not load it, since it would tell who an applicant is (blind review).

Related: docs/memory/core/application-review-overview.md, docs/memory/core/application-review-decisions.md, docs/memory/core/application-review-ranking.md
