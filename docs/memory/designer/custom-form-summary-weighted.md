---
name: custom-form-summary-weighted
description: A choice's card in the Summary of submitted forms counts answers or the sum of a number box of the form ("people, not answers"), picked on the card and kept in the address
module: form_summary
---

## How does a choice count people instead of answers?
- Architect (2026-12-26, #19476): its card has a select "Counted by": "Answers", or "Sum of <number box>" for each number box of the form ([[custom-form-number-box]]). A form without one shows no select. A table question, a ranking and a rating have none.
- A family of four that chose fish counts four. The export does not change, and no total stands on the public site.

## Where is the pick kept?
- In the address alone: `count=12-34,15-34`, the choice's field id and the box's (`pg_form_summary_sums()`). The toolbar's links, the period arrows and both filter forms carry it; the tab "Submissions" drops it. A pair that names no choice or no number box of the form is ignored.
- A pick opens the page again and comes back to that select (`#pg_form_summary_count_<id>`).

## What is a share of?
- Of what the submissions that answered the choice come to, each once. With check boxes the bars can so add up to more than 100%, as with answers.
- An empty number counts 0, and so does one that is not written as a number; the card says how many of each. The number reads as on the box's own card: both use one `pg_form_number_answers()` over all of its answers, so a unit left out there counts 0 here.

## Which queries run?
- One more for a list or a radio group (`pg_form_summary_weighted_query()`: answer and number, each pair once), two for check boxes (the second counts a submission once). Same filter, folder rule and "sent only" as the others.
- MariaDB 10.11, 50,000 submissions, five fields: 0.2 s more for a box of nine different numbers, 0.5 s for 50,000 different ones.

## Can an assistant make a number box?
- Yes: the type `number box` of `propose_form` ([[workspace-flows-assist-form-new]]), drawn as `<input type="number" step="any">`.

Tests: `tests/form_number_box_test.php`.

Related: docs/memory/designer/custom-form-number-box.md, docs/memory/ui/form-summary-tab.md
