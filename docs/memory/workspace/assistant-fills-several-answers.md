---
name: assistant-fills-several-answers
description: An assistant fills check boxes and pick lists that take several answers (a dish's diet, a volunteer's days); a single box stays the person's own
---

## Can an assistant fill check boxes that take several answers?
- Yes, on a new record (`record_new`), a new submission and a stored one (`form`). `ws_answer_is_several()` in `includes/workspace/answer_fields.php`: a check box field, or a pick list with "allow multiple", that has two options or more. Until then the diet of a dish, the days of a volunteer or the extras of a car hire was refused as "no field that is filled here".
- A check box field with one option is a statement of the person and is never filled (`assistant-leaves-statement-box.md`). The number of options tells the two apart, so a caller gives the fields their options first (`ws_answer_fields_optioned()`); without them a field counts as a single box.

## How are several answers carried?
- In a change as one text, an option a line, in the form's order (`ws_answers_several()` in `ws_changes_input()`), so that the card, the comparison with the record and an Undo work as for a text. The site keeps a `form_data` row for each; the writers part the lines, and none left is one empty row, as the form writes it.
- Given as a list, on lines, between "|", or between commas (an option that holds a comma itself, as "1,5 kg", is found whole). Another letter case is taken. One that is no option refuses the whole answer and names the options.
- The answer given replaces the stored ones: it is the whole set, not an addition. The same set in another order is no change.
- A card shows them in one line, with commas.
- A required one left out of a new submission is refused with its choices named; the way over `complete: false` is told only for a single box.

## Does a duty of the Site keeper fill them?
- Only a category of its article: any other such field is the site's to say, and its own list leaves it out before this one reads it.

Tests: `tests/workspace_answer_fields_test.php`.
