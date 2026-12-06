---
name: bug-hunt-areas-feedback-surveys
description: Bug hunt of the survey settings (includes/fn/feedback_surveys.php, 2026-12-06): faults fixed, what was read clean, what was left
module: feedback_surveys
---

## What was hunted?
- `includes/fn/feedback_surveys.php` and `tests/feedback_surveys_test.php`, with how `edit_feedback_survey.php`, `messages_surveys.php`, the sends and the answer page read them: touchpoints, the starting points and their defaults, texts per language, the edit screen's input and checks, the list's words, the store, "Send me a test", the select choices.
- Fifth hunt near the surveys; the others: `bug-hunt-areas-satisfaction-surveys.md`, `-feedback-sends.md`, `-feedback-report.md`, `-feedback-followup.md`.

## Which faults were fixed? (hunt PR, see the PR number in git log)
- "Send me a test" called `email()` with no sender: PHPMailer refuses an empty From, so on a site whose system mail uses no connected account every test failed with "check the mail server". It now goes from the site's address under the store's name, as a real send (`pg_feedback_survey_test_mail()`).
- The list read "1 days after an event" (the event, course and form starting points wait one day) and "Every 1 months": one hour, one day and every month now have singular sentences.
- A disabled user was offered as the fallback or escalation user, though the follow-up treats one as nobody. Only enabled users are offered; a stored disabled one reads as none on the next save.
- A choice question could list another number of choices in another language. An answer is stored as the first language's choice at the same place, so visitors of a shorter list could not pick the rest and a longer one stored their own word. Save now refuses it.

## What was read clean?
- The starting points (off, e-mail, review invitation on, the periodic one commercial and NPS), the decode of a stored row (only the touchpoint's filter keys, typed), the texts decode, the fallback to the first language.
- The input: ids not offered read as 0, the kind kept once sent, the 90-day delay, the periodic ranges, the form choice's value, the extra question without a first-language label dropped, the WhatsApp part.
- The stored columns and their round trip, Delete only while no send was queued else Archive, the archived survey's 404 on the edit screen, the e-mail preview escaped.

## What was left?
- The edit screen's selects cut at 500 events and 1,000 form fields: a survey whose event or field falls past the cut shows "Any" and a save widens it. Rare, not changed.
- Two extra questions with the same wording share one prefill on the answer page; not changed.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/ui/messages-area-survey-edit.md
