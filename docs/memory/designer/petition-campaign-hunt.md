---
name: petition-campaign-hunt
description: Bug hunt of one petition (2026-12-25, #20647): the designed form, the number, the bar and the names, the news question, 6,000 signatures in a day, paper signatures, the closing, the hand-over
module: custom_form, form_subscription, submitted_form_import
---

## What was walked?
- On a sandbox, site clock US/Central: a designed page with the form, a count strip, a bar to 5,000 and the list of names, in Turkish, German and Arabic (right to left); signing, signing twice, a mistyped address, three presses at once, twelve people at once, 6,000 rows, 300 signatures from a CSV, the form switched off with a page open, CSV and Excel, Delete All Forms.

## What was fixed?
- A ticked news box was lost, an empty one kept as a refusal: `custom-form-lone-box.md`.
- Who said no to news got the mail that asks to confirm the subscription: `core/form-double-opt-in.md`.
- The bar fell back to nothing at 1,000 signatures: `widget-attr-bindings.md`.
- "yes", "no" and an option's label in a paper list came in as answers of their own: `ui/submitted-form-import-options.md`.
- Delete All Forms ran under the host's time limit: 6,044 entries took 38 s. It lifts the limit as Delete Selected does.
- Who sent a form that closed meanwhile read "The form is disabled.". Now: that nothing was saved, with the way back to the page (`pg_cf_late_refusal_html()`); an application programme's own text gets the same link.

## What read clean?
- One signature for one drawing, whatever the presses; the wrong address sent back with ticks and comment kept.
- The count in each page language's figures, and "Show only when" on it (5000 or more) in all three.
- The page with 6,300 signatures in 0.13 s, Submitted Forms, Summary and exports in 1 to 2 s.
- The confirmation link in another browser, a second press, its mail and page in the signer's language.
- CSV and Excel in the order signed: every alphabet, line breaks, a cell starting with "=" kept as text.
- A form switched off: the page keeps count, bar and names, and says in its language that it takes no entries.

## What was left?
- The visitor's hourly limit (10 an address) is the site's, not a form's: a school signing from one address needs it raised in Site Settings › Accounts and sign-in › Forms and spam.
- The count is of complete submissions: a deleted or hidden one leaves it, and nothing keeps the number once all are deleted.
- An imported signature stands under the day of the import, first among the latest names, and a person already in the list comes in again.
- The Submitted Forms list's Summary shows a lone box as 100 % of those who ticked it.
- Not tried: a real mail server, a phone, a CDN, printing, the designer's canvas, the file opened in Excel itself.

Related: docs/memory/designer/forms-counted-hunt.md, docs/memory/ui/form-survey-life-hunt.md, docs/memory/core/form-double-opt-in.md
