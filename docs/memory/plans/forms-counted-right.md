---
name: forms-counted-right
description: Plan (owner 2026-12-04): a form widget standing on several pages is held as one form by its form name, and a form says whether it waits for a reply
---

## What is asked?
- Owner (2026-12-04, `workflow/decisions-made-product-160.md`): "Form adı ile tutulsun", and a "Waits for a reply" setting that starts by the form's fields.
- Today: the form widget is a shared component and makes one form per page it stands on, each named after its page (`designer/custom-form-sync.md`, `designer/custom-form-model.md`); `pg_cf_ensure_form_page()` keeps form names unique and numbers a second one. Every complete submission without a reply counts as unanswered.

## What binds every step?
- A page keeps its own `custom_form_pages` row, its fields and its submissions. Nothing collected is moved, merged or renamed by an update.
- One form in a list is every page form with the same form name. The page a submission came from is `forms.page_id`; no column is added for it.
- A name is shared only by the pages of one form widget; any other form that asks for a taken name is numbered as today.
- Fields of the pages of one name are matched by their name, as the widget matches them.
- The reply setting has one column, approved: `custom_form_pages.awaits_reply`, 1 waits, 0 does not, 2 not chosen. Not chosen means the rule: a form with a text area field waits. Default 2, so no row is rewritten and a new form starts by the same rule.
- A content form (the blog form, a collection; RP1 of `record-pages-measured`) waits for no reply whatever the column holds.
- Every new sentence through `lang()` or `_sdT()` with its Turkish (`tools/tr_add.php`). A step that draws a screen opens it at 1440 and 390 px.

## Which steps?
- `forms-counted-right-steps.md`: FN1 to FN5, one PR each. The holder, the architect, marks lines `free`.
- Order: FN1 and FN4 at once; FN2 and FN3 after FN1; FN5 after FN4 and after RP1 has landed (both change `pg_submitted_form_list_unanswered_sql()`).

## What is left out?
- Joining the forms of one name into one stored form.
- A count of how often a shared part was shown, per part: after the release.
- Notifications and auto-replies: each page's form keeps its own.

## How does it close?
- The last step's PR writes what lasts into `designer/custom-form-sync.md`, `ui/dashboard-v2-forms-card.md` and `ui/submitted-forms-answered-filter.md`, and deletes the plan files.

Related: docs/memory/plans/forms-counted-right-steps.md, docs/memory/workflow/decisions-made-product-160.md, docs/memory/plans/record-pages-measured.md
