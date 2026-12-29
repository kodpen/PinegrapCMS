---
name: assistant-screen-fill-rows
description: How fields of one label are told apart when the assistant fills the open form: the word of the row or part beside the label, on the card, in the list the model reads and in the report
module: assistant_panel
---

## What does a repeated field say?
- Its label with the row or part of the screen it stands in: "Qty (Blue shirt)", "Qty (Row 2)". A label that stands once on the screen stays bare.
- The same words stand on the card, in the `screen_fields` list the model reads, in the tool's `written`, on a waiting card of an outside fill and in the report the card is drawn from after a reload.

## Where does the word come from?
- `placesOf()` in `assets/js/pg_assistant_fill.js`: the fields of one label are parted where the page parts them, one part an element. A part is called by what it shows: its legend, heading or `aria-label`, a table row by its row header or its first cell of plain words. A number there is the row's number.
- A part with no such words, or with the words of another one, is called by its place: "Row 2". Parts within parts are named one after another: "Qty (Summer, Row 2)".
- A name is cut to 40 characters, at most three parts are told. A lone price or amount is no name. A heading right before a part names it. A part with no name that is no row adds nothing, unless two fields would then read alike: then each is told by its place.
- Rows are counted with the shut ones, so "Row 2" is the second on the page.
- The values typed in the row's other fields are never its name: a fill may change them.

## Who writes the word "Row"?
- The browser sends `row`, a list of names (text) and places (numbers); `ws_ai_fill_label()` makes the label, so the word is in the person's language. The names under "Changed with them:" are made in the browser with `words.row` of the fill.

Related: assistant-screen-fill.md, assistant-screen-fill-writer.md, assistant-screen-fill-hunt.md
