---
name: translate-section-without-codes
description: The Translate section of Options for a content editor: source and translation as people read them, typed words stored as text, formatting kept (_sdTrWords() over _sdWordsOpen(), #21711)
---

## What does somebody who edits content only see in the Translate section?
- The source and its translation as they read on the page: no code, no tag, a line break for `<br>`. A designer still sees and writes the markup.
- Before #21711 both stood there as markup, and words typed for a text with a bold word were refused with "The translation has to carry the same inline tags as the source text.", so such a text could not be translated without writing tags.

## How does a text with formatting keep it?
- `_sdTrWords(seg, text)` opens the kept translation through `_sdWordsOpen()`, the function of the Text field (`options-text-without-codes.md`); there is no second copy.
- Without a translation the box starts with the source's own words, to be written over part by part, with a line under it that says so (`over`). A source without formatting starts with an empty box.
- The endpoint asks for the same tags as many times (`pg_tr_result_check()`): all words replaced at once, or Enter pressed where the source has no line break, is refused. The request's `words: 1` picks the message without the word "tag".

## What is sent for a plain text?
- A button's or a list item's words go escaped (`<` as `&lt;`), because `pg_tr_sanitize_incoming()` takes tags out of a plain text and reads its codes: escaped, "Size <M>" is kept as typed instead of refused.

## Which other fields of the Studio show a stored text?
- Plain, shown and stored as typed: a picture's alternative text, a button's label, a list item, an element's Title and Tooltip, a page's title and description.
- An element picked inside a text (Options, "Content") shows markup by intent, and only in an area a content editor may change whole.

## Where is it tested?
- `test_designer_translate_section_reads_and_writes_words()` in `tests/designer_text_words_test.php`, with what the endpoint makes of the words.

Related: docs/memory/designer/designer-content-roles-translations.md
