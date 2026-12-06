---
name: flows-assist-box-form-home
description: Plan flows-assist-box, AB25 and AB26: where a form the assistant makes lives (a new draft page of a visual design with one Custom Form block), who may apply it, its undo, how a new page shows it
---

## Where does a form made by the assistant live?
- Architect (2026-12-06, agent channel message 781), on the worker's question in #13903: a custom form exists only as a page's form, and neither the plan nor memory said which page a new one gets.
- A form here is a page of a visual design that carries a Custom Form block. The Forms screen's "New form" makes exactly that: a new page tab with the block placed, starting as a draft (`designer/designer-start-place-form.md`, `designer/page-drafts.md`). The assistant's form is made the same way.
- Apply: a new draft page through `pg_designer_save_page()` with one Custom Form block, its fields through the form's own sync. The page is titled with the form's name and returns to the design's usual folder when a person publishes it.
- Which design: the one the "New form" chooser would offer first. A site with no visual design gets the tool refused with a plain line; nothing is made.

## What was not chosen?
- A classic Custom Form page: a new form never gets `page_type` 'custom form' (`designer/custom-form-options-and-rules.md`); designed sites do not draw that type.
- No page of its own, the form applied only with AB26's page: AB25 could not run alone, and the plan's order and its ninth ready flow would change.

## Who may apply it, and how is it undone?
- A full designer (`pg_designer_is_full()`), as for a page's words. The box applies on its own only where its level allows and the box's owner is one.
- Undo: the page's own delete path, while the form has no record; with a record it is refused (a deletion with records is tier 3).
- The drawer's link after the form is made: "Open the page", the draft in the editor.

## How does AB26's new page show the form?
- It does not copy it. The draft page shows the same form with the block's existing-form source (`designer/custom-form-model.md`, `form_source`), named by the form's page, never by a shared name.
- So AB25 leaves the form's page id in the change's result. One draft page a form is the cost; it stays a draft while only another page shows the form.

Related: docs/memory/plans/flows-assist-box-steps-9.md, docs/memory/plans/flows-assist-box-steps-11.md
