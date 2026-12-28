---
name: messages-area-survey-edit
description: Add and Edit survey (edit_feedback_survey.php, FD2): Question, Sent after, Sent by, Low scores, After the answer cards, status column, the texts JSON and filters, Send me a test
module: feedback_surveys
---

## How is the edit screen laid out?
- `edit_feedback_survey.php` on the edit layout (form column, status column, save bar), gate `manager`. Five cards follow.
- Question: name, kind as a segmented choice, question and comment label per site language (tabs when the site has more than one), Extra questions folded: three slots, short text or single choice.
- Sent after: the touchpoint, its filter, the delay in hours or days, at most 90 days; the periodic one: every N months, active in the last M months.
- Sent by: E-mail, SMS, WhatsApp; Service message or Commercial, the periodic one Commercial fixed; with WhatsApp, "WhatsApp template" and a list per variable (`platform/feedback-whatsapp.md`). Low scores: fallback user, the user who joins after 48 hours (both from the enabled users of role 3 and up: a disabled one takes no low score), a public Workspace channel.
- After the answer: the review invitation switch, a line and link to Google Reviews when no place is set.
- A survey that has been used (`pg_feedback_survey_used()`) keeps its kind: Save with another score is refused with "The score cannot be changed once the survey has been sent." (`known['kind']` of `pg_feedback_survey_input()`), since its stored scores, bands, sums and the mails already out are of that kind.
- An empty question or comment label uses `pg_feedback_default_texts()` for the kind, shown as the field's placeholder.
- Status column: the On switch with its pill, the e-mail preview (`pg_feedback_mail_html()`, buttons not links), Send me a test, Delete or Archive. Script `assets/js/feedback_survey.js`, served as written.

## What is stored?
- `pg_feedback_survey_input()` (pure) reads the form: ids the screen did not offer read as 0, a filter keeps only its touchpoint's keys. Filters: booking `service`, ticket `event` (those with reservations; `commerce/calendar-event-names.md`), course `course`, form `form`, `field` (a pick list or radio field, 0 for "when it is sent") and `value`, mail `box`, queue `place` (walk-in queue places, Place / Any place), periodic `every` and `active`; delivery none (`filter` NULL).
- A form survey's choice field belongs to one form (`known['fields']`, field id => form id): with "Any form" the field's form is stored, a field of another form is refused ("The choice field belongs to another form. …"), a field the screen did not offer reads as none.
- `texts`: `{"question": {lang: text}, "comment": {lang: text}, "extra": [{"type": "text"|"choice", "label": {lang: text}, "choices": {lang: [..]}}]}`; an extra question without a label in the site's first language is dropped; a choice needs two choices, and another language that lists choices lists as many, in the same order (an answer is stored as the first language's choice at the same place). Languages: `pg_feedback_survey_languages()`, the translation source first.

## What does Send me a test do?
- From the edit screen it saves, then sends; from the list it sends the stored survey. The e-mail in the site's first language to the signed-in user's address, subject "[Test] <question>", from the site's address under the store's name as a real send (`pg_feedback_survey_test_mail()`), through `email()`.
- A test writes no answer row. Its scores and "Don't ask me again" open the answer page in test mode, signed for the survey and the user who asked, valid 7 days, saving nothing (`platform/feedback-answer-test.md`). Ten an hour per user: `waf_rate` bucket `feedback_test|<user id>` (`PG_FEEDBACK_TEST_HOURLY`).
- SMS and WhatsApp surveys are tested by e-mail too.

Test: `tests/feedback_surveys_test.php`.

Related: docs/memory/ui/messages-area-surveys-tab.md, docs/memory/platform/feedback-store.md
