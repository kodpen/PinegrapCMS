---
name: submitted-forms-option-filter
description: The box of a question in Submitted Forms' advanced filters: when a text names one of the options and finds that option alone, when it is searched inside the answers, the case rules
module: submitted_form_list
---

## What does a text in a question's box find?
- A text that is one of the question's options, by its value or its text and without case, finds the answers that are that option. "Satisfied" listed the "Dissatisfied" answers too, and 1 on a 0 to 10 scale every 10 (#19234).
- Any other text is searched inside the answers.

Related: docs/memory/ui/submitted-forms-answer-columns.md, docs/memory/ui/submitted-form-overview.md
