---
name: application-review-my-reviews
description: "My reviews" (AR3b): opened by programme membership with no Forms right, the queue, the scoring screen, blind review, "I know this applicant", reminders 3 and 1 days before a round's end
module: application_my_reviews
---

## Where is it, and who opens it?
- `my_reviews.php` (list) and `my_reviews.php?review=<id>` (scoring screen). Code: `includes/fn/application_my_reviews.php`, loaded with `require_once` by the screen and `job.php`; pure parts tested in `tests/application_my_reviews_test.php`.
- Any signed-in panel user who is an active reviewer (`revoked_at` 0) of an open or closed programme (`pg_application_review_member()`); no Forms right, no `validate_forms_access()`. A non-member gets 403 on the list.
- Every read is the user's own: `pg_application_my_review()` joins the reviewer row on `user_id` and refuses a conflict (status 3) or a draft programme (404).
- Menu row 28 "My reviews" (forms icon), untitled group after 27, built by membership (`ui/main-menu-categories.md`).
- The role 3 ladder is unchanged (architect, 2026-11-20): a member with no other right opens the screen by its address, e.g. the reminder's link (sign-in keeps `send_to`).

## How is the list laid out?
- A programme a card: name, days left ("The round has ended" at 0), "Round N · X of Y sent", a progress bar, the queue as rows with a pill: To do (0), Started (1), Sent (2). No conflicts.

## What does the scoring screen show?
- Shared with the outside juror's page (`application-review-jurors.md`).
- Two columns (`lg:col-7` / `lg:col-5`): Answers, Scores. Each criterion a 1 to 10 segmented control, its weight, a folded Note; the Weighted total below.
- Foot: "Send the review" (the one fill, confirmed), Previous and Next (save, then move), "I know this applicant" opening a reason card.
- A sent review, one of a round no longer current, or one whose round is over (`pg_application_review_open()`) is read-only. A post says why (`pg_application_review_closed_message()`).

## What does blind review hide?
- Off: nothing. On: the title is "Application <entry id>" instead of the reference code; fields with a contact field, `email address` fields and the programme's `blind_fields` read "Hidden" (`pg_application_blind_hides()`).
- Uploads show as a link, an image field's under its photo (`platform/form-photo-small-copies.md`). Office-use-only fields are never shown: not the applicant's.

## How are scores saved?
- `my_reviews.js` posts the form with `autosave=1` on each change (notes after 1.2 s); answers and refusals are JSON. A save sets status 1 and `scores` (criterion id => {score, note}). Nothing typed: a To do stays To do. Sent elsewhere meanwhile: the save fails.
- Send needs every criterion scored: status 2, `total` = weighted sum × 100, `submitted_at`, an `audit_log` line `score` on `application_entry`, the round's scores recombined (`application-review-ranking.md`), `application.scored` announced (`application-review-report.md`); then the next open entry opens.

## What does "I know this applicant" do?
- A reason is required (500 chars): status 3, `conflict_reason`, scores cleared, `audit_log` line `conflict`. Then only that entry is given out again from the round's plan (`pg_application_assignment_read()`), so the fewest-loaded pool member without it gets it; nobody free leaves it short for the managers' Reviewers tab.

## How do reminders work?
- The general job (`pg_application_reminders_run()`): for open and closed programmes, from 3 days before the current round's `ends_at` and again from 1 day before, each reviewer with open reviews (0, 1) gets one e-mail with the count, the days really left and the link. Stage rule: `pg_application_reminder_stage()` on the latest `reminded_at` of their open rows; the last day's comes even if the 3 days' was missed.
- Claimed by one conditional `UPDATE … SET reminded_at` per reviewer before the mail. Jurors get their own link.

Related: docs/memory/core/application-review-reviewers.md, docs/memory/core/application-review-programme.md, docs/memory/core/application-review.md
