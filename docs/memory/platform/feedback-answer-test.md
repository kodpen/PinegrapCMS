---
name: feedback-answer-test
description: Test mode of the survey answer page (feedback.php?p=): the test e-mail's signed links, 7 days, survey and user named, the page drawn as the real one with a strip, nothing written
module: feedback_answer
---

## What does the test e-mail link to?
- Owner (2026-12-18): "Send me a test" opens the answer page's test (agent channel; before, the test e-mail's buttons led nowhere and said nothing).
- The test e-mail's scores and "Don't ask me again" link to `feedback.php?p=<test token>` (`&s=<score>`, `&stop=1`), built by `pg_feedback_test_links()`. No login: it opens from a phone.
- The test token (`pg_feedback_test_token_make()` / `_check()` in `includes/fn/feedback.php`) signs the survey, the user who asked and the issue time with its own HMAC prefix; four parts, so it never passes for an answer or stop token. Valid `PG_FEEDBACK_TEST_DAYS` (7).
- `pg_feedback_test_find()` gives the survey while it is not archived and the user is still enabled; else, or for an expired or broken link, the real link's 404 card.
- The page is drawn as the real one from `pg_feedback_test_row()` (id 0, unanswered, no record), with a strip on top: "This is a test of the answer page. Nothing you send here is saved."
- Nothing is written: no autosave of the chosen score, Send goes to `&sent=1` (the thank-you, the review invitation, "Change my answer"), the stop POST to `&done=1`; no answer row, no `feedback.received`, no follow-up or escalation, no `stopped`. Every write in `feedback.php` sits behind `!$fb_test` (pinned by `test_feedback_test_page_writes_nothing`).
- A delivery survey's test shows no product review invitation: no order stands behind it.

Test: `tests/feedback_answer_test.php`.

Related: docs/memory/platform/feedback-answer.md, docs/memory/ui/messages-area-survey-edit.md
