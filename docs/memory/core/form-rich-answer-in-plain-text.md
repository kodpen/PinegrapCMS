---
name: form-rich-answer-in-plain-text
description: How a form's rich text answer reads in a plain text e-mail, a subject line and a flow's value (tags gone, links with the site's whole address), and which other plain texts carry one
module: content, forms
---

## How does a rich text answer read in a form's plain text e-mail?
- As text, with each link's whole address behind its words: `See our page (https://example.com/contact-us)`. Symptom fixed: the mail printed `<p>See <a href="{path}contact-us">our page</a></p>` (#19676).
- An answer of a plain text area that holds "<" typed by the person stays as typed.

Related: docs/memory/core/mail-rich-text-in-plain-text.md, docs/memory/designer/custom-form-rich-text.md
