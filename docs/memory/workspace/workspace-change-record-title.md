---
name: workspace-change-record-title
description: A proposed change's card names a submission by its title and its form, its answers by their labels, an attribute by its title and a stored word by its screen's: ws_change_card_name()
---

## How does a card name a submitted form?
- By `ws_change_card_name()` (`includes/workspace/change_record_title.php`): the answer to the Title field, as the form's list and the tag do; without one the reference code. Every place that names a record to a reader who may open it asks this function; every other kind goes on to `ws_change_record_name()`.
- Where "Form" stood, the card says the form's name ("Blog"): the place the record lives in. A sentence with no such line, as a bulk change's sample, gives the form and the code of a record without a title.
- Symptom: a post an assistant proposed was shown as "Form: K7D2M9QX", with "Complete: No" and one line of raw field names.

## And its answers?
- A row each under the label the form draws (`ws_change_answer_rows()`), an empty one left out of a new record; a change shows only the answers it changes, an emptied one too. The label is the one a decision names (`ws_change_answer_label()`).
- The row of a file (an upload field, `ws_cp_rows()` in `change_picture.php`) stands under the same label, also in "See the difference" of a flow's job (#22340). Symptom: `cover_image:` above the picture while the other answers had their labels.
- "Status: Incomplete" instead of "Complete: No": the words of Submitted Forms.

## Does a title reach a decision?
- No. A decision, a scheduled action's message and an Undo keep `ws_change_record_name()`, and a submission taken away is "Form #12" there: every member of the channel reads them.

## Which words stand for a stored one?
- A product's options and a variant set's options go under the attribute's title (`pg_product_attribute_title()`), not its name.
- `ws_change_stored_words()`: a payment period, a carrier's service, a short link's destination, a contact group's subscription type, a commission's status and the site's date and time format in the strings of their screens. File formats stay as they are.
- A new enum field needs its words there or in `ws_change_enum_label()`: `tests/workspace_change_record_title_test.php` walks every kind and fails on a stored word a person would read raw.

## And a step of a chain?
- It takes its name, place and rows from the entry of its card, so it follows the same rule.
- A step on a record an earlier step makes is called what that step calls it, and its answers go under the labels of that step's form (`ws_change_step_makes()`). Symptom: such a step's card said "Form" and nothing else.

## What does the card of a deleted submission warn of?
- "This deletes the record for good." It said "It is set back to incomplete. Nothing is sent." instead for a complete one: only a change of the status has that line.

Related: docs/memory/workspace/workspace-change-names.md, docs/memory/workspace/workspace-change-field-labels.md, docs/memory/workspace/assistant-chain-card.md, docs/memory/commerce/product-attribute-title.md
