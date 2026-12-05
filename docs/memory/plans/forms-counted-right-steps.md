---
name: forms-counted-right-steps
description: Steps FN1 to FN5 of plan forms-counted-right: one name for a shared form widget, the dashboard card and Submitted Forms by form name, the awaits_reply column, the "Waits for a reply" setting
---

## Where is the plan?
- `forms-counted-right.md`. Its holder, the architect, marks lines `free`.

## Which steps?
- FN1 (M, `free`) A shared form widget gives its pages one form name.
  - A form widget in "new form" mode that stands on more than one page (`_cf.ids` holds several pages) writes one form name to each of those pages' forms; `pg_cf_ensure_form_page()` lets a name be shared among the pages of one widget only and numbers every other form as today.
  - The widget's form settings: "Form name", and under it the line "This form stands on N pages" with the pages' names. A name typed on one page is written to all of them at the save.
  - A widget never saved with a name keeps each page's present name. No name changes at an update.
  - Test: the shared name, a stranger numbered, the name kept without a save.

- FN2 (M, `free`) The dashboard holds forms by name. After FN1.
  - Form submissions card, "By form": the page forms of one name are one bar with their total, most first; a row opens Submitted Forms on that name and the period (`ui/dashboard-v2-forms-card.md`).
  - The weekly digest's form lines and the API's read of forms with counts: the same grouping; fields are added, none removed.
  - Test: two pages of one name as one row, the order, the link's state.

- FN3 (M, `free`) Submitted Forms holds forms by name. After FN1.
  - The form chooser and the advanced filter's form list: one entry per name, with " · N pages" when it stands on more than one; choosing it narrows to all its pages.
  - Narrowed to a name on several pages: a column "Page" and a filter by page; field columns and field filters match the fields by name across the pages. The export follows the list.
  - A link that names one page's form still opens that page's submissions.
  - Test: the conditions for a name, a field filter across two pages. Screen check: the chooser and the list.

- FN4 (S, `free`) The column: a migration step in the open version, with the idempotent helpers, rerun twice.
  - `custom_form_pages.awaits_reply` TINYINT NOT NULL DEFAULT 2 (1 waits, 0 does not, 2 not chosen). No row is rewritten.
  - A copied form (`pg_cf_copy_form_settings()`) and a template's form carry the value. The PR body names the `[SCHEME]` item. No reader yet.

- FN5 (M, `free`) "Waits for a reply". After FN4 and after RP1 of `record-pages-measured` has landed.
  - One pure rule says whether a form waits: a content form never; 1 and 0 as stored; 2 by its fields (a text area field waits).
  - `pg_submitted_form_list_unanswered_sql()` leaves out the forms that do not wait, so its readers follow: the Next up card's Reply row, the forms card's unanswered tag and foot, the weekly digest, the "Not answered" filter (not offered on a form that does not wait).
  - The form's settings, in the designer and on the panel's form screen: the switch "Waits for a reply" with the line "Submissions count as not answered until someone replies."; it shows the rule's answer until it is changed. Not shown on a content form.
  - The unread count in the menu stays for every form.
  - Test: the rule and the SQL for a contact form, a sign-up form, a form switched each way. Screen check: the setting and the card.

Related: docs/memory/plans/forms-counted-right.md, docs/memory/workflow/decisions-made-product-160.md
