---
name: forms-counted-hunt
description: Bug hunt of forms counted by name (2026-12-11): shared form name, Submitted Forms and dashboard by name, awaits_reply; fixed, read clean, left
module: submitted_form_list, form_reply
---

## What did the hunt look at?
- A form widget giving its pages one form name, Submitted Forms and the dashboard's Form submissions card holding forms by that name, `awaits_reply` and "Waits for a reply", on a sandbox at 1,440 and 390 px, light and dark (#15050). Sample: one name on three pages, one written "contact US", 3,000 rows on one page, replies sent and not, a form that waits for no reply, a 90-character name, a role 3 user with no form.

## What was fixed?
- Page settings refused every save of a page of a shared form ("form name already in use"): `designer/custom-form-shared-name.md`.
- The dashboard's bar for a name on several pages opened Submitted Forms with every form ticked: `ui/forms-list-by-name.md`.
- "Not answered" stayed on a picked page that waits for no reply and emptied it: `ui/submitted-forms-answered-filter.md`.
- The list and the dashboard spelt one form name two ways: `ui/forms-list-by-name.md`.

## What read clean?
- The card's figure, bars, content tag, "not answered in the last 24 hours" (22 on the card, 22 rows in the list), the bar's count against the list (566 = 566), the empty period and a user with no form.
- The chooser entry and its total, the Page filter and column, the field boxes a link empties, Export of a name on several pages (fields merged, 3,047 rows), the phone toolbar (scrolls sideways by `ui/screen-toolbar-phone-rows.md`).

## What was left?
- "Waits for a reply" is kept per page form: a widget on three pages switched off on one still counts the other two as not answered. Whether it belongs to the form name is a product question, named in #15050 for the architect.
- With the advanced filters on, the disabled chooser's "Disabled" is cut by its caret at 1,440 px; looks only.

Related: docs/memory/designer/custom-form-shared-name.md, docs/memory/ui/forms-list-by-name.md, docs/memory/ui/dashboard-v2-forms-card.md, docs/memory/designer/custom-form-awaits-reply.md
