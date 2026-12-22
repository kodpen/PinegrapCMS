---
name: code-editor-lint-php-xml
description: Which valid PHP the code editor's syntax lint does not mark: a PHP tag left open at the end, PHP blocks inside a tag (_blankPhpInTags), and what stays marked
---

## Why is a PHP tag left open at the end not marked?
- PHP code fields use the HTML grammar, which reads `<?php` as a processing instruction that must close. PHP leaves `?>` out at the end of a file and a Dynamic Region's code keeps its opening tag (`prepare_for_eval()`), so such a field was red at its first character. `_phpOpenToEnd()` (`assets/js/pg_code_editor.js`) skips the error at a `<?` that no `?>` follows (#17433).

## Why is PHP inside a tag not marked?
- `<form <?=$attributes?>>` and `<option<?php if ($a): ?> selected<?php endif ?>>` were red: the HTML grammar takes the block for markup, ends the tag there with an error node and reads the tag's other attributes as text. 77 of the 88 starter layouts (`data/layouts`) had false marks (#17473).
- `_blankPhpInTags()` blanks such blocks out in a copy of the text, character for character (a word where the block is an unquoted value, else spaces). `_syntaxLinter()` parses the copy in an `EditorState` of its own, so a mark fits the editor's text. HTML only; a text without such a block is checked on the editor's own tree.
- Skipping the error node alone would hide a real fault later in the same tag (`<form <?=$a?> class="x>`): the grammar never reads that part as a tag.

## What stays marked?
- Bare PHP (no `<?php`) read as HTML, issue #17428.
- PHP inside a `<script>`, read as JavaScript (3 starter layouts), and an element opened and closed in different PHP branches (1 layout).
- XML self-closing tags such as the sitemap's `<xhtml:link/>`, issue #17429.

## How is it tested?
- `tests/code_editor_hunt_test.php` runs `_syntaxLinter()` under Node on the bundled engine: `code_editor_hunt_lint(array(array('html', $text), …))` gives each text's marks.

Related: docs/memory/core/code-editor-syntax-lint.md
