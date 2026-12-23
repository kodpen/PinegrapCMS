---
name: custom-form-sent-once
description: A site form sent again after Back (#18144): pg_form_drawing, the digests in the session, what counts as the same answers, the sentence on the confirmation, quiz, files, fee, save for later
module: form_sent_once
---

## What happens when a site form is sent again after Back?
- Before: a second submission, a second contact, the e-mails and the flow once more. A CAPTCHA only turned it into an error first.
- Now the same drawing with the same answers makes nothing. The visitor lands on the confirmation the first submission led to, with "This form was received already, so nothing was sent again."
- The same drawing with changed answers, and a form opened anew, are a new submission.

## How is the same drawing known?
- `pg_form_drawing`, a random key printed by `pg_cf_drawing_field()` beside `pg_form_issued`, so all three renderers carry it.
- `pg_form_issued` cannot tell: a page with a form is sent `no-store`, so Back loads it anew with another drawn time while the browser fills the answers in again. A script keeps the key in `history.state` and puts it back on Back.
- `pg_form_issued` is not put back on purpose: a fee form's own check (`pg_form_payment_resent()`) goes by the drawn time alone and would take changed answers for the same form.
- A page from the page cache or a proxy may give two visitors one key: the list is in each visitor's session, so neither is taken for the other. The page file cache never stores a page that carries a form token.

## Where is it checked and kept?
- `includes/fn/form_sent_once.php`, loaded by `custom_form.php` and `courses.php`, not by `functions.php`.
- `pg_form_sent_once_open()` runs after the form token and before every check the first submission changed: a spent CAPTCHA question, a title in use, a trial membership granted, a programme closed since.
- `pg_form_sent_once_remember()` runs right before each redirect of a success. A submission that ended earlier (an error, a hook that ends the request) is not remembered.
- `$_SESSION['software']['forms_sent_once']` holds the last 20 as SHA-256 digests with the address to go to, never the answers.

## What counts as the same answers?
- The whole post without what a page drawn anew changes: the form token, the drawn time, the CAPTCHA's fields. A new hidden field with a value per request must join that list, or no form is recognised.
- An attached file by its name, size and contents. Chromium fills the file in again on Back; a file missing the second time is a changed answer.

## How do the special forms behave?
- Quiz not passed: the visitor sees the same score again, and no second result is stored.
- Save for later: "This form was saved already, so nothing was saved again…". Saved and then submitted are two different posts.
- Fee: a submission that owed a fee is not remembered here; `pg_form_payment_check()` keeps its own rule.
- Two requests at once: PHP's session lock runs them one after the other, so one submission is made.

## Where is the sentence drawn?
- `pg_form_sent_again_notice_inject()`, called by `pg_course_notice_inject()`, which `get_page.php` runs on every page it draws: above the confirmation message, or at the top of a next page. Said once, dropped after a minute; the look is the lesson notice's (`pg_course_notice_html()`).

Tests: `tests/form_sent_once_test.php`.
