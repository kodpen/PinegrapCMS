---
name: import-wordpress-paragraphs
description: How a WordPress post's text gets its paragraphs in the import: one centred <p> beside bare paragraphs, blocks with blank lines inside, what stays as written; http and https export namespaces
module: importers
---

## Which texts get paragraphs?
- `pg_import_wp_autop()` in `includes/import/wordpress.php` follows WordPress's own rule for the classic editor: text apart by a blank line is a paragraph and a single line break a `<br>`, also when the text holds a `<p>` already. That editor writes a `<p>` only for a paragraph with a style of its own (a centred picture) and leaves the others bare.
- Architect (2027-01-01): do as WordPress does; what the block editor wrote is not touched; `http://` and `https://` export namespaces are both read.
