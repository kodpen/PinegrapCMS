---
name: designed-form-question-retired
description: "Take it off the page, keep the answers": a designed form's question that is no longer asked, where the choice is remembered, where it shows, how it comes back or is deleted for good (#19438)
module: form_answers, custom_form
---

## Can a question go from the page while its answers stay?
- Yes, since #19438: the save's dialog has a third answer, "Take it off the page, keep the answers". Later saves of the page do not ask about that question again.
- Before, the only answers were "delete the answers" and "do not save" (`designed-form-answers-kept.md`).

## Where is the choice remembered?
- In the field's own row: `form_fields.rules`, key `retired`. No column of its own.

Related: docs/memory/designer/designed-form-answers-kept.md, docs/memory/designer/custom-form-sync.md
