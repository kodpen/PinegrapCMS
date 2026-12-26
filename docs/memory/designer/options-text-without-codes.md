---
name: options-text-without-codes
description: Options "Text" for a content editor shows a text as people read it, no entity codes, and stores what is typed as text (_sdWordsOpen()); one icon per element in the Overview and Options; Compare's sentences (#21685)
---

## What does somebody who edits content only see in the Text field of Options?
- The text as it reads on the page: `Q&A`, never `Q&amp;A`; `<b>` for `&lt;b&gt;`; `<br>` as a line break; no tag. A designer's fields keep showing markup.
- Before #21685 the raw markup stood there, so a person typed into codes, and "<b>" typed there became a tag.

## Which texts hold markup and which are plain?
- Markup, printed as written: a content heading, paragraph, link, span and text (`_SD_RICH_TEXT_CONTENT`, asked through `_sdTextIsMarkup(node)`).
- Plain, printed escaped: every semantic element (a list item, a table cell, a label), a button, a badge, a picture's alternative text. Their fields show and store the text as typed; never decode them.

## How is an edit stored?
- `_sdWordsOpen(text)` gives `shown()`, `set(value, caret)` and `stored()`. It cuts the markup into units (tag, code, character) and changes only the units under the edit: other tags, words and codes (`&middot;`, `&nbsp;`) keep their bytes.
- What is typed goes in escaped, Enter as `<br>`. A bare `&` or `<` already in the text is escaped with the first change, or new words beside it could make a code or a tag.
- A bold word or a link emptied while typing waits for its new words; still empty, it is left out of what is stored. Words typed right after a link stand outside it.
- The end of a paragraph or a list item shows as a line break; deleting that break joins nothing, the markup stays.
- The words put back as they were give the first text back byte for byte; a field opened and left makes no undo step.
- Pass the caret (`selectionEnd`): without it two edits read as one long change and the markup between them goes.

## Where else is it used?
- "This place" of a placed component (`style_designer_overrides.js`): the same for a content editor on a markup text; hints and the head's summary read without codes for everybody.
- A plain text typed in place there is read as `textContent`; as `innerHTML` it stored "R&amp;D", which the site printed as a code.
- `_sdTextWords(node)`: the one-line words of the Overview's row hint and its search ("Q&A" is found).

## Which icon does an element have?
- One function, `_sdIdIcon()`: the Overview's rows, its search, "Move to", the head of Options, several elements selected. A heading shows its level (H1 to H6; no tag is an H2), one drawn as another tag that tag's; a component its own palette icon (a button was a box); a system widget `bi-cpu`.

## How do Compare's sentences avoid saying a word twice?
- `pg_compare_changes.js` takes the sentence `<code>_<kind>` when `TEXT` has one: `words_text` "Text changed", `other_text` and `other_link` "Another setting of the … changed".
- `moved_like`: "Box moved into another Box". A name that only repeats the kind ("Section" on a section) is no name.
- A new sentence is added in `TEXT` and in `texts()` of `style_designer_compare.js`; a test compares the two.

## Where is it tested?
- `tests/designer_text_words_test.php` (1,500 random edits among them), `component_overrides_place_test.php`, `designer_compare_changes_test.php`.

Related: docs/memory/designer/designer-content-roles-text-nodes.md, docs/memory/designer/designer-compare-changes.md
