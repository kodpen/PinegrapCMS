---
name: record-edit-in-place-rich-as-text
description: "Edit content here" on a formatted text: edited in its formatted form in the element that holds it, else in the panel; what a click, a letter and a click without a change do for every kind of field
module: record_edit
---

## How is a formatted text edited in place?
- A formatted field is bound through `text` (no element offers `html`), and the page prints its markup. It is always edited in its formatted form, with the small text bar; its paragraphs, links and pictures stay.
- Fixed (#21674, issue #21665): a click showed the stored tags as words and one letter saved the whole text escaped (`&lt;p&gt;…`).
- `drawnRich()` in `style_designer_recordedit.js` finds the element that holds the text. Blocks cannot stand in a `<p>`: the browser ends it empty and draws the text after it, so those nodes get a `<div data-re-of>` in the Preview's document, and the frame is on that.
- No element holds it whole (a link inside a link, words that are not the record's): no frame, the field is in "Fields not on this page". Nothing is guessed back onto the markup.
- A post's title made from a formatted field (`__post_title`) is drawn as its words, and opens in its formatted form while edited.

## What does closing without a change do?
- Nothing is saved, and the page's own drawing comes back (`s.drawn`, for the value `s.was`): a cut with "…", capitals, a figure "12.500,5", a date's format, line breaks. A letter typed and taken back is no change either.
- While edited, a cut or formatted value shows whole as the record holds it ("12500.5"); a change shows that way until the save draws the page again.

## Which field does what?
- Text, long text, address, amount, a link's words: the stored value, characters as typed. Number: "12500,75" is stored 12500.75. Date: the calendar. A picture's description: in the picture's menu. A choice, a link's address: not in place.
- The Preview has no language of its own: the text written is the source language's, translations follow the save.
- Two fields of one name are drawn joined ("Ada, Izmir"); the frame edits the first. Words typed around tokens in a text are not framed.

## What does the server refuse?
- `pg_rec_edit_markup_as_words()`: a field holding tags, sent without one but with its first tag written in words, is `invalid`. It stops a Studio window opened before the update.
- A formatted text sent with no tag at all is taken: taking the formatting off is the person's choice, and the item's history keeps the text before it.

## Two people on one record?
- A stored value that is neither the one sent nor the one started from is a conflict, both are shown (`record-edit-in-place-server.md`).
- Fixed (#21674): a change the save did not carry (refused in place, or typed while the save ran) took the answer's value as its start, so its own later save passed over the other person's text unasked. `takeFields(list, sent)` keeps the value it started from.

## Which test guards it?
- `tests/record_edit_rich_text_test.php`.

Related: docs/memory/designer/record-edit-in-place-preview.md, docs/memory/designer/record-edit-in-place-spots.md
