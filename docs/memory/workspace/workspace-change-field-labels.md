---
name: workspace-change-field-labels
description: Which words name a field of a proposed change: the edit screen's label, one list for card, decision, assistant and its proposal's answer; a product's refused short_description
---

## Where does a field's name come from?
- From one list, `ws_change_types()`: the label there is the edit screen's own string. The card, the decision, the record drawer, the instructions of an assistant, the answer to its proposal and `change-types` of the API read it; no place writes a name of its own.
- Two parts of a screen with the same labels are told apart by the part: "Work › Address 1", "Home › Address 1". A product's custom field has the label of Site Settings (`ws_change_custom_label()`).
- A field whose box is named otherwise than a card can say ("Amount" under Compare-at Price, a choice of two shown as Yes and No) stands with its reason in `pg_test_field_label_exceptions()` of the test.

## What was wrong?
- Symptom (#21616): asked for a product's "short description", Pinegrap AI said it proposed the short description, and the card wrote the Product Name. It was told bare keys; the key `short_description` is the column of the box "Product Name", and the answer to its proposal named no field.

## What is an assistant told of a field?
- `ws_change_field_told()` (`includes/workspace/change_fields.php`): name, shape, label, and half a sentence where two fields are easily mixed up (`ws_change_fields_meant()`).
- A key that reads as a field the record does not have goes by another name: a product's `short_description` is `product_name` (`ws_change_fields_renamed()`). The key itself is refused of Pinegrap AI, a model assistant, Claude's answer, an OAuth connection and a job (`ws_change_fields_misread()`). An application's own key may still send it, as `GET /products` gives it, and both names are read.
- The steps of a chain are asked too and named `chain[1]`: every door hands over `ws_api_proposal_sent()` or the tool's steps, never `changes` alone.
- A product group, a variant set and a row of a variant set's `variants` keep `short_description`.

## What happens to a field the record does not have?
- It is refused with the nearest fields by name and label and the instruction to ask the person (`ws_change_field_unknown()`). Nothing maps it to another field.

## What does a proposal answer?
- `card`: per field its name, label, old and new value as the card shows them (`ws_change_card_told()`); a bulk change its labels and first three records (`ws_change_bulk_told()`). Over the API the same list is `cards` in a dry run, and `label`, `from_shown`, `to_shown` in the answer. A chain is answered with one entry a step (`ws_change_cards_fields_told()`), `on` naming the step whose new record it is made on; a step on a record not made yet has no old value.
- A card told in a later turn or read back with `read_card` names each field by its label: "Product Name: Shirt" (`ws_change_card_row_told()`).

## And the open form?
- `fill_screen` follows the same rule by the screen's own labels: `ws_ai_fill_called()` names the box, a name the screen has not is refused with the nearest, and `written` gives label, old and new value (`assistant-screen-fill.md`).

## How is a new field added?
- With the string its edit screen draws, or an exception with its reason: `tests/workspace_change_field_labels_test.php` walks every kind and fails on a field with no label, two of a kind alike, and a label that is not its box's.

Related: docs/memory/workspace/workspace-change-card-names.md, docs/memory/workspace/assistant-product-guide.md, docs/memory/commerce/product-name-label.md
