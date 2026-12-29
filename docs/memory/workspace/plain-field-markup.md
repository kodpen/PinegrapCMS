---
name: plain-field-markup
description: Plain text fields on an assistant's change card: HTML refused, a reference tag <#contact:5> turned into the name, text between < and > shown as stored; read_record names plain and rich fields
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
- Many records on one card too (`bulk.php`): rows of new products or variant sets, texts generated for each, and the value or values a bulk change sets (`ws_bulk_texts()`, which also words a reference tag).
- A person's own typing (quick edit, "New …") and a flow's or a scheduled change's values are not: they pass `$typed` to `ws_changes_input()`.

## How does the card show a plain text? (#22212)
- As it will be stored: "5 < 7, size <M>" whole, entities not decoded, on the card, in "Compare", the difference drawer and what the model is told of its card. It is printed escaped. Before, `<M>` was left out and the assistant said the site deletes it.
- `ws_plain_field_sort()` tells the sort of a field of any kind: `html` (named there), `tags` (the Workspace's own texts, `ws_plain_field_tag_kinds()`) or `plain`, which a new kind is until it is named. HTML and the Workspace's texts are shown by their words.
- A form's answer is plain when its field has no rich text editor. One stored as HTML in such a field shows its code.
- A decision is posted: `<@user:5>` in a value is left out there (`ws_plain_field_line()`, `ws_change_pair_said()`).

## What happens to a reference tag in a plain field? (#22205)
- `ws_plain_fields_worded()` turns `<#contact:515>` into the record's name before the card is kept, through `ws_plain_text()` like a message's. The number alone ("#515") where the asker may not see the record, it is gone, or the text says the name already; kind and number where the application that proposes does not read the kind.
- Not for a field that draws tags, a person's own typing, and the message of a reply to a submission, which is refused with a tag.

## How does a card show a tag in a text that takes tags? (#22476)
- By the record's name, in a chain and alone; "Deleted record" when gone, its kind when the reader may not open it: `ws_plain_field_named()` in `ws_changes_map()`. The API and the model keep the tag. Before, `<#form:760>` stood raw.
- A tag written loosely (`#form:760`) is stored as the tag, so the record made holds it tagged.
- An answer to an e-mail with a tag is refused.

## How does the model know which field takes what?
`read_record` answers `text_fields`: "simple HTML" or "plain text, no HTML tags" for each answer of a submission, and the HTML fields of a product or group. The system text and the tool's description say nothing of it: they have no room.

## Why did HTML in a rich text answer show as code?
The page prints an answer raw only when `form_data.type` is `html`, and an applied change always stored `standard`. `ws_change_write_form()` stores `html` for a rich field's HTML. An assistant's HTML there is first cleaned with `pg_sanitize_rich_text(…, 'editor')`, before it is kept on the card, so undo finds the stored value.
