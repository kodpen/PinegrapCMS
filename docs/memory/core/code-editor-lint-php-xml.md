---
name: code-editor-lint-php-xml
description: Which valid PHP and XML the code editor's syntax lint does not mark: a PHP tag left open at the end, PHP blocks inside a tag (_blankPhpInTags); XML and SVG as a language of their own
---

## Why is a PHP tag left open at the end not marked?
- PHP code fields use the HTML grammar, which reads `<?php` as a processing instruction that must close. PHP leaves `?>` out at the end of a file and a Dynamic Region's code keeps its opening tag (`prepare_for_eval()`), so such a field was red at its first character. `_phpOpenToEnd()` (`assets/js/pg_code_editor.js`) skips the error at a `<?` that no `?>` follows (#17433).

## Why is PHP inside a tag not marked?
- `<form <?=$attributes?>>` and `<option<?php if ($a): ?> selected<?php endif ?>>` were red: the HTML grammar takes the block for markup, ends the tag there with an error node and reads the tag's other attributes as text. 77 of the 88 starter layouts (`data/layouts`) had false marks (#17473).
- `_blankPhpInTags()` blanks such blocks out in a copy of the text, character for character (a word where the block is an unquoted value, else spaces). `_syntaxLinter()` parses the copy in an `EditorState` of its own, so a mark fits the editor's text. HTML only; a text without such a block is checked on the editor's own tree.
- Skipping the error node alone would hide a real fault later in the same tag (`<form <?=$a?> class="x>`): the grammar never reads that part as a tag.

## How is XML read?
- `xml` (also `svg`) is a language of the facade: the HTML grammar with `selfClosingTags`. In HTML `<x/>` is a tag left open, so the sitemap's `<xhtml:link … />` put a mark before `</url>` (#17429). HTML editors keep the HTML reading of `<div/>`.
- Only the parse differs: `_baseLanguage()` gives XML editors HTML's completions, rankers and Emmet.
- `pg_code_editor_language()` (`includes/fn/editor.php`) answers `xml` for `xml`, `svg` and their MIME names: Site Settings › SEO, "Additional sitemap.xml Content", and the Edit File screen (`editor_edit_file.php`).
- The File Manager's file window asks `pg_explorer_editor_language()` (`view_folder_and_files_f.php`), which answers `xml` for `.xml` and `.svg` too.
- Still opened as `html`, so still marked: the Create File screen (`updateMode()`, `create_file.php`).

## What stays marked?
- Bare PHP (no `<?php`) read as HTML, issue #17428.
- PHP inside a `<script>`, read as JavaScript (3 starter layouts), and an element opened and closed in different PHP branches (1 layout).
- A CDATA section outside a `<style>` or `<script>` in XML: the HTML grammar does not know it.

## How is it tested?
- `tests/code_editor_hunt_test.php` runs `_syntaxLinter()` under Node on the bundled engine: `code_editor_hunt_lint(array(array('html', $text), …))` gives each text's marks.

Related: docs/memory/core/code-editor-syntax-lint.md
