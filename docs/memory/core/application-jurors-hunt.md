---
name: application-jurors-hunt
description: Code bug hunt of the application review desk's outside jurors, correction link and Reviewers tab (2026-12-19): what was fixed, what read clean, what was left
module: application_jurors
---

## Which area was read?
- `includes/fn/application_jurors.php`, `includes/fn/application_reviewers.php`, `application_juror.php`, `application_fix.php`, and the Reviewers tab's posts in `edit_application_program.php`.

## What was fixed? (#16687)
- A declined or otherwise decided entry that was still not eligible kept an open correction link: a fix turned it eligible behind the decision. The link now says "A decision was made on your application, so it can no longer be changed." (state `decided`, 410), and the save never moves a decided entry.
- The correction page took every value posted for a pick list or radio button, so a hand-made post stored two answers in a single-choice field. Only a check box group and a multiple pick list keep several now (the multiple pick list was cut to one at first, #16725).
- "Give out applications" gave entries to a panel reviewer whose account was deleted or disabled; nobody could open them. Such a reviewer is in no pool now.
- "Send the link again" mailed a link whose round was over, which only opens "This link has expired". It is refused now.
- The `fix` audit line named only the eligibility change; it now lists the fields written.
- Tests: `tests/application_jurors_test.php`, `tests/application_reviewers_test.php`.

## What read clean?
- The juror token: HMAC of reviewer id and `created_at` under the site key, so two jurors or two sites never share one; `hash_equals` on the stored sha256; only lower-case 64 hex taken; a bad or cut token is 404, withdrawn 403, expired 410, and a closed state writes nothing (autosave 403).
- A juror reads only their own row's reviews (`pg_application_juror_review()` by reviewer id, not revoked, no conflicts); another programme's entries are never reachable. The page sends `Referrer-Policy: no-referrer`, no-store, no framing; the audit lines carry the reviewer id, never the token.
- The correction link: random 32 bytes, sha256 stored, a new one replaces the old; only the named fields are drawn and written (a posted field outside them is ignored), uploads are checked before anything is written, other answers stay.
- Reviewers: adding the same person again updates the row (unique key on programme, user, e-mail); Remove keeps sent reviews and conflicts; a re-run of "Give out applications" keeps started and sent reviews and adds nothing twice (`INSERT IGNORE`, unique entry and reviewer); every post sits behind `validate_forms_access()`, the folder rule and the form token.

## What was left?
- A re-added juror who had sent reviews gets the same link back, as the row keeps its id and `created_at`: the old mail works again. Documented as "puts them back" in `application-review-reviewers.md`.
- Reminders (`application_my_reviews.php`, already hunted) still mail a panel reviewer whose account is disabled but not deleted.
- A correction saved in the instant a manager decides the entry writes the answers though the entry is no longer moved; a race of one request.

Related: docs/memory/core/application-review-jurors.md, docs/memory/core/application-review-correction-link.md, docs/memory/core/application-review-reviewers.md
