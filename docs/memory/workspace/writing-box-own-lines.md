---
name: writing-box-own-lines
description: What ends a line in a Workspace writing box ("\n" in the text or a <br>); ownLines() before a list, quote, heading, rule or code takes its lines; why text goes in line by line (#23192)
---

## What ends a line of the box?
- A `<br>` or a `"\n"` in a text node. The box is `white-space: pre-wrap`, where Chromium writes Enter, Shift+Enter and a pasted line break (`insertLineBreak`) as `"\n"`, inside a mark too; `setMarkup()` opens a stored text with `<br>`. Code that asks for the lines must read both.
- Enter while a phone's keyboard composes a word can leave a `<div>` straight in the box: a line as well (`unwrapLines()`).

## What does ownLines() do?
- It ends every line with a `<br>` straight in the box, cutting a mark that spans two lines (`raiseBreak()`), makes an item that holds several lines as many items, and keeps the selection. Cards, chips and headings are left alone. The stored markup does not change by it.
- It stands before `boxLines()`, which ends a line only at a `<br>`: in `toggleList()`, `toggleHeading()`, `insertRule()`, `toggleCode()` over several lines, `itemEnter()` and `listKey()`. A new function that asks `boxLines()` for lines calls it first and reads `selectionRange()` again after it.

## What was the fault?
- "- ", "> " or "# " on a new line, and the buttons, took all the lines typed above into one item and glued the words of two lines, and that was stored. It was there since lists came to the box (#1897); the tests missed it because they read parsed boxes, which hold `<br>`.

## What does code do over several lines?
- One `<code>` a line (`lineRanges()`, `codeIn()`); pressed again with every selected word in code it takes them all off. Items, cards and headings in between keep their words plain.

## Why is a text put in line by line?
- `execCommand('insertText')` given a line break makes a `<div>` of each line in Chromium. Dictation, a saved reply, an Assistant's text (`insertText()`) and a dropped text go through `pastePlain()`.

## How is it checked?
- `tests/workspace_editor_own_lines_test.php` runs the functions under Node on `tests/helpers/text_dom.js`, a small document with text nodes; `tests/helpers/small_dom.js` is another one, without them.
