---
name: import-wordpress-paragraphs
description: How a WordPress post's text gets its paragraphs in the import: one centred <p> beside bare paragraphs, blocks with blank lines inside, what stays as written; http and https export namespaces
module: importers
---

## Which texts get paragraphs?
- `pg_import_wp_autop()` in `includes/import/wordpress.php` follows WordPress's own rule for the classic editor: text apart by a blank line is a paragraph and a single line break a `<br>`, also when the text holds a `<p>` already. That editor writes a `<p>` only for a paragraph with a style of its own (a centred picture) and leaves the others bare.
- Architect (2027-01-01): do as WordPress does; what the block editor wrote is not touched; `http://` and `https://` export namespaces are both read.
- Before #24303 one `<p>` anywhere left the whole text as it was: a post with one centred picture came in as a single paragraph.

## Which texts stay as written?
- One with a `<!-- wp:` mark (the block editor).
- One with `<p>` in which no words stand bare beside a blank line: pasted HTML and Squarespace's texts, which come through the same function. Nothing in it changes, line breaks neither.

## What does a block come to?
- The text between two block tags is read by itself (`pg_import_wp_lines()`), so a heading or a list right under a line of text no longer ends up inside its paragraph, and no `<br>` stands beside a block.
- A `<div>`, a quotation or another holder: paragraphs when a blank line stands in it, else as written. A list item or a cell: only when it has several.
- A `<p>` over several lines gets `<br>`; a blank line in it, or a block, ends it.
- `<pre>`, `<script>`, `<style>`, comments and embedded players are set aside first and come back letter by letter.
- A comment (`<!--more-->`), a lone tag and a picture by itself get no paragraph; a shortcode left in the text is text and gets one.

## Which namespaces does the file's reader take?
- `pg_import_wp_children()` asks for the `http://` form, then `https://`, for the export's own, `excerpt/`, `content` and `dc` names: a search and replace over an export rewrites them with the addresses. Such a file was read as empty.

## How is a name with entities shown?
- WordPress writes "Tips &amp; Tricks" into the file. `pg_import_wp_name()` decodes a name where the reader gives it out, so the check's "First items" and the report show it as it reads (#24303).
- `&lt;`, `&gt;` and an `&amp;` in front of another entity stay: the writers of records and pages take tags out and decode once more, and a name such as "Using the &lt;h1&gt; tag" would lose its word there.

Tests: `tests/import_wordpress_test.php`.

Related: docs/memory/platform/import-wordpress.md, docs/memory/platform/import-record-texts.md, docs/memory/platform/import-squarespace.md
