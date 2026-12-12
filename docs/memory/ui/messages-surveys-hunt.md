---
name: messages-surveys-hunt
description: Bug hunt of Communication › Surveys (list, Add and Edit survey, Results, 2026-12-11): seven faults fixed (Enter sent a test, dark preview, overflow at 390 px), what read clean, what was left
module: feedback_surveys
---

## What was hunted?
- `messages_surveys.php`, `edit_feedback_survey.php`, `messages_survey_results.php` and their helpers, at 1,440 and 390 px, light and dark: empty list, a row of every touchpoint and channel, a 150-character name, an archived survey, a refused save. The sends, the answer page and the follow-ups were hunted before (`platform/feedback-loop-hunt.md`).

## What was fixed?
- Enter in a field of Add or Edit survey clicked the form's first submit button, "Send me a test": it saved and mailed a test (and used one of the ten tests an hour). The form now opens with a hidden Save button.
- The e-mail preview is light whatever the panel's theme (`data-bs-theme="light"`, `color-scheme: light`, the surface colour): in dark its dark text stood on a dark box. Its row of eleven NPS buttons scrolls inside the box; it pushed the page wider than 390 px.
- The delay's unit select keeps its width (`flex-shrink-0`); it shrank to "s…" beside the number.
- The empty list's card has `p-5`; its sentence touched the border.
- Results: Group by sits in a `.pg-report-strip`, so its seven choices scroll in their row on a phone. A tools row select ends at its row (`.pg-report-field > .form-control` max-width 100%): a long survey name made the page 1,400 px wide at 390. A long word among Frequent words breaks inside its card (`.pg-gather-line > .text-break`); it ran past the screen even at 1,440.
- Pinned by `tests/messages_surveys_screen_test.php` (source checks).

## What read clean?
- List: kind, Sent after words, channel, status pill, Delete while unused / Archive after, the confirm texts, the row's test posting the stored survey.
- Edit: posted values kept after a refused save, kind locked once sent, filters kept to the touchpoint's keys, extra questions' choice rules, the 404 for an archived or missing id, the starting points.
- Results: scope (one survey or a kind), month bounds, staff grouping only for role <= 2, record links' parameters (`edit_booking.php`, `view_order.php`, `edit_submitted_form.php` take `id`), Excel.

## What was left?
- On a phone the Add survey bottom sheet is short: one starting-point card shows at a time and the rest scroll. The height is the shared drawer's.

Related: docs/memory/ui/messages-area-surveys-tab.md, docs/memory/ui/messages-area-survey-edit.md, docs/memory/platform/feedback-report.md
