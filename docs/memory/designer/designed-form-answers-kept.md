---
name: designed-form-answers-kept
description: A page's copy has a form widget of its own, and a save that would delete a form field with answers asks first or is refused, naming the page and the number (#19170)
module: custom_form, page_copy_parts
---

## Does a copied page share its form with the first page?
- No. Duplicate Page gives the copy a form widget of its own, so a question changed on the copy stays on the copy (#19170).

## What happens when a save would delete a field that has answers?
- The server refuses the save until the person says yes; the question names the page and the number of answers.

Related: docs/memory/designer/custom-form-sync.md, docs/memory/designer/custom-form-page-copy.md
