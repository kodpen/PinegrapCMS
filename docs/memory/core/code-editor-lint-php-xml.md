---
name: code-editor-lint-php-xml
description: Which valid PHP and XML the code editor's syntax lint does not mark: an open PHP tag at the end, PHP in a tag or a script, PHP branches read one at a time, XML and CDATA; what stays marked
---

## Why is a PHP tag left open at the end not marked?
- PHP code fields use the HTML grammar, which reads `<?php` as a processing instruction that must close. PHP leaves `?>` out at the end of a file. `_phpOpenToEnd()` (`assets/js/pg_code_editor.js`) skips the error at a `<?` that no `?>` follows (#17433).

## Why is PHP inside a tag not marked?
- The grammar takes the block in `<form <?=$attributes?>>` for markup, ends the tag there with an error and reads its other attributes as text (#17473). `_blankPhpInTags()` blanks such blocks out in a copy, character for character, and `_syntaxLinter()` parses the copy, so a mark fits the editor's text. HTML only.
- Skipping the error node alone would hide a real fault later in the same tag.

## How is PHP inside a script read?
- `_blankPhpInScript()`: an echo (`<?=`, `<?php echo`) becomes a value, or space where a statement or property starts and another follows; any other block becomes space, or a value where one has to stand (`= <?php show() ?>;`). JSON scripts get digits.

## How are PHP branches read?
- The grammar reads `if` and `else` one after the other: `var a = 1 2;`, or a `<ul>` and a `<div>` both open. `_phpReadings()` blanks out the branches not taken, so each branch stands in a text of its own; the lint asks it only when the first check marks something.
- `if`s with the same condition text go together. An `if` without `else` is taken, but where another on its condition takes its `else`.
- In markup a mark stays when the first check and a reading both have it; a reading alone may join branches that never go together (a layout clean in the first check had such marks). In a script the readings alone say.

## How is XML read?
- `xml` (also `svg`) is a language of the facade: the HTML grammar with `selfClosingTags`; `_baseLanguage()` gives it HTML's completions, rankers and Emmet. HTML keeps its reading of `<div/>` as a tag left open (#17429).
- `_blankCdata()` blanks CDATA sections out; in a `<style>` or `<script>` only the section's own marks go, so the code is still checked. A section left open is marked.
- `pg_code_editor_language()` (`includes/fn/editor.php`) serves Site Settings › SEO and Edit File, `pg_explorer_editor_language()` the File Manager's file window, `updateMode()` (`create_file.php`) the Create File screen.

## What stays marked?
- Bare PHP (no `<?php`) read as HTML, issue #17428.
- PHP inside a `<style>`: read as CSS.
- An element opened and closed under conditions written differently (`$a`, then `!$b`), or in `switch` cases: the text does not tell them from a real fault. So does a text that would take more than 40 readings.

## How is it tested?
- `tests/code_editor_hunt_test.php` runs `_syntaxLinter()` under Node on the bundled engine: `code_editor_hunt_lint(array(array('html', $text), …))`. The starter layouts (`data/backups/english_default/layouts`) have no mark. After a change, also break them on purpose (a closing tag taken out) and compare which faults stay marked.

Related: docs/memory/core/code-editor-syntax-lint.md
