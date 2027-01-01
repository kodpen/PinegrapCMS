---
name: forms-after-december-hunt
description: Bug hunt of forms on designed pages after late December's changes (2027-01-01, #24038): a footer contact form under an application form, in two languages: fixed, read clean, left
module: form_widget_parts, form_widget_settle
---

## What was walked?
- On a sandbox, in the Studio and as visitors: an application form (file, choices) and a footer component holding a contact form, on three pages, one with the contact form twice; English and German; the record, the mails, a page's copy.

## What was fixed?
- After one form was sent, its thanks stood in the place of both (`two-form-widgets-one-page.md`).
- In the second copy of a form a label chose in the first one (`shared-component-fresh-ids.md`).
- A draft of the footer's form could not be completed once a question of it was taken off with its answers kept: it was asked for the application's questions.
- A staff save wrote the other form's staff-only default ("Internal score: 0") into the record, which then belonged to no form.
- The mails of the contact form listed every question of the application, empty.
- A question taken off and put back (undo) was missing in the automatic mail list for good, and every later one with it (`designed-form-question-retired.md`).
- The Studio sent staff to an edit mode designed pages do not have (`custom-form-render.md`).

## What read clean?
- Both forms refused in turn, also without scripts: messages, marks and answers stand on the form that was sent.
- In the Studio: a field renamed, duplicated, made staff-only and back, deleted with its answers kept, the whole widget deleted from the footer and brought back by undo. The fields of all three pages followed, and a second changed page waited unsaved.
- A page open from before: a choice taken off meanwhile is refused in the page's language and the rest stays typed; a question taken off is dropped; a renamed one lands right.
- A copied page has its own application form and shares the footer's.
- German labels, choices, errors and thanks; the sender's copy of a form sent from the German page.
- A draft page, published after the form changed: its fields follow. The CSV export has each answer under its own heading. The Site API completes a record by its own form's questions.

## What was left?
- "Show this field if" on a staff-only field: no visitor sees the question, staff are refused for it (issue #24048, needs a decision).
- Not reached: a signature beside two forms, the record widget, a flow's start, the import, a mail list that lost a question before the fix (it stays as it is).

Related: docs/memory/designer/two-form-widgets-one-page.md, docs/memory/designer/form-widget-pages-hunt.md
