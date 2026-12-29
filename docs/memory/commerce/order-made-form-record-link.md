---
name: order-made-form-record-link
description: An order line and the form record it made name each other: forms.made_by_order_item_id, who sees the link on View Order, on Edit Submitted Form and in the API, what a deletion and a copy do
module: order_made_forms, order_completion
---

## How do an order and the form record it made name each other?
- `forms.made_by_order_item_id` (indexed) keeps the order line that made the record; `pg_order_complete_line_form_create()` writes it in the record's INSERT when the order completes. The order is read through `order_items`. One line has a record per unit with "One Form per Quantity".
- A product with Submit Form opened a record of its own and neither side showed the other. `forms.order_id` is another thing: the order that pays the form's fee (`designer/typed-submission-fee.md`).
- 0 for a record no order made, one the line only updated, and every record from before the column: nothing is guessed and the screens say nothing (owner's terms: `workflow/decisions-made-schema-108.md`).

## Where is it shown, and to whom?
- `includes/fn/order_made_forms.php` holds every reader; before the upgrade it reads and writes nothing, and orders complete as before.
- View Order: "Submitted form: <reference code>" in the line's grey line, the first ten of a line, then "and N more". For the manager role and above, or Manage Forms with edit rights on the form's folder. One read an order, whatever its number of lines.
- Edit Submitted Form: "Made by order" in Summary, for who may open orders. Where the line has answers, a sentence under it says the order keeps its own copy (#23155): a name corrected in the record alone stayed as it was on the ticket and in the check-in list. The other way round: `order-line-answers-edit.md`.
- GET /orders/{id}: `items[].made_submissions` (`id`, `form_id`), needs forms:read, forms of the owner's folders only. A submission: `made_by_order_id`, `made_by_order_item_id`, null without orders:read.

## What stands in a record when nobody answered the product's form?
- A counter sale or an API order: a `^^field^^` of the product's form is empty in the record, its comments and the e-mailed page (#23155, `pg_order_product_forms_unanswered()`); it stood there as `^^first_name^^`. The search for the record to update still sees the answers as given.

## What does a deletion, a second completion or a copy do?
- A deleted order, or a line a marketplace drops, sets its records' column to 0 before the lines go (`pg_order_made_forms_forget()`): the database may give a deleted line's id to a new line. The records stay. A new place that deletes lines of a completed order calls it too.
- A deleted record leaves nothing: the order reads the records there are.
- A second completion of the same order never reaches the lines (`order-completion.md`), so it makes and links nothing.
- A copied order has lines of its own, which made no record.

Related: docs/memory/commerce/order-completion-lines.md, docs/memory/api/form-submitted-source.md
