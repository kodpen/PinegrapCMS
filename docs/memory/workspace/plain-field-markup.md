---
name: plain-field-markup
description: An assistant's proposal with HTML for a plain text field is refused; read_record names plain and rich fields; the look after a change finds code shown as text (#21870)
---

## Which fields of a record take HTML?
- A form's answer: a text area with the rich text editor on (`form_fields.wysiwyg` 1), or an answer stored with `form_data.type` `html`. Every other answer is plain text, which the page prints escaped.
- A product: Full Description, Details, Out of Stock Message, Order Receipt Page Message. A product group and a variant set: Full Description, Details.
- A calendar event over a proposal: none, its name, location and short description are plain. A page: none, its title and descriptions are plain.
- One place holds this: `ws_plain_fields_of()` in `includes/workspace/change_plain_fields.php`.

## What happens when an assistant writes HTML into a plain field?
- `ws_changes_input()` refuses the proposal and names the field and the tag. Nothing is stripped silently.
- Only a tag the change adds is refused: one already in the text does not stop another edit or an undo.
- "a < b", "Size <M>" and a written-out `&lt;` are text (`ws_plain_field_tags()`): a tag has an attribute or its closing tag, or is a line break.
- Rows of many new products or variant sets, and texts generated for many records, are held to it too (`bulk.php`).
- A person's own typing (quick edit, "New …") and a flow's or a scheduled change's values are not: they pass `$typed` to `ws_changes_input()`.

## How does the model know which field takes what?
`read_record` answers `text_fields`: "simple HTML" or "plain text, no HTML tags" for each answer of a submission, and the HTML fields of a product or group. The system text and the tool's description say nothing of it: they have no room.

## Why did HTML in a rich text answer show as code?
The page prints an answer raw only when `form_data.type` is `html`, and an applied change always stored `standard`. `ws_change_write_form()` stores `html` for a rich field's HTML. An assistant's HTML there is first cleaned with `pg_sanitize_rich_text(…, 'editor')`, before it is kept on the card, so undo finds the stored value.
