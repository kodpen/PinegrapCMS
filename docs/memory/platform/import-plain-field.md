---
name: import-plain-field
description: The line under a field of the import's mapping step when a formatted text (a post's Body, a collection column with HTML) goes to a plain text field: when it shows, for which sources
module: importers
---

## When does the mapping step warn of a plain field?
- A row marked `formatted` whose chosen field is a text box or a text area without the rich-text editor (`pg_import_field_plain()`): a line under the select says that headings, links, tables and pictures will be lost, and the way out (turn on the editor in the field's form, or choose another field). It shows as soon as the field is chosen and does not block.
- Before, only the report named the pictures, after the import.

## Which rows are marked?
- WordPress's Body (`pg_import_wordpress_mapping()`), so Squarespace's site content too.
- Of a Webflow or Wix collection, each column with HTML in its first 50 rows (`pg_import_collection_formatted()`): the file names no column's kind. A new reader that brings posts marks its own row.

Tests: `tests/import_plain_field_test.php`.

Related: docs/memory/platform/import-screen.md, docs/memory/platform/import-record-texts.md
