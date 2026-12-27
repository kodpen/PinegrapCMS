---
name: plain-field-markup
description: An assistant's proposal with HTML for a plain text field is refused; read_record names plain and rich fields; the look after a change finds code shown as text (#21870)
module: workspace/change_plain_fields
---

## Which fields of a record take HTML?
- A form's answer: a text area with the rich text editor on (`form_fields.wysiwyg` 1), or an answer stored with `form_data.type` `html`. Every other answer is plain text, which the page prints escaped.
- A product: Full Description, Details, Out of Stock Message, Order Receipt Page Message. A product group and a variant set: Full Description, Details.
- A calendar event over a proposal: none, its name, location and short description are plain. A page: none, its title and descriptions are plain.
- One place holds this: `ws_plain_fields_of()` in `includes/workspace/change_plain_fields.php`.
