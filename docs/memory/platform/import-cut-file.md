---
name: import-cut-file
description: Content import: an XML export that ends early or is damaged: the check screen's warning, the status "Done, but the file ended early", how the reader knows, what a CSV cannot tell
module: importers
---

## What happens with an export that breaks off?
- The check says so before anything is written: a warning above "Where it goes" with the title of the last whole item. The import can still be started; it writes the whole items before the break.
- The finished import then has the status "Done, but the file ended early" (its page and Earlier imports), and its page repeats the warning. `imports.status` stays `done`; the mark is `cut` in the `report` column, so no column was added.
- No half item is written: an item the parser cannot finish ends the reading.
- Symptom before (#21066): the status was Done with no word of the missing posts, and two PHP warnings in the error log.

## How does the reader know?
- `pg_import_wordpress_next()` (`includes/import/wordpress.php`) asks libxml for a fatal error after each step and leaves `cut` (true or false) and `last` (the last whole item's title) in the cursor. Squarespace's site XML goes through it.
- `pg_import_<kind>_cut($cursor)` is an optional part of the reader contract: null for a whole file, else `array('last' => title)`. `pg_import_cut()` asks it, in the check and at the end of the run.
- The check reads the file once. When its 20 seconds end before the file does, only the last 64 KB are looked at for the closing `</rss>`; the warning then names no item, the finished import does.
- libxml reads ahead and never hands out what ends within about 500 bytes before the break. `pg_import_wp_left_items()` reads those items back from the file's last megabyte.
- White space, comments and other text (a plugin's warning) after `</rss>` leave the file whole. Before, such text lost the last items without a word.
- A character XML does not allow, in the middle of a file, stops the parser as a cut does and gives the same warning; an item that ends right before it may be left out, and the title named is the last one read.

## Which other readers have the same silence?
- The CSV readers (WooCommerce, Shopify, Squarespace products and customers, Webflow, Wix): a CSV has no closing mark, so a file cut between two rows cannot be told from a whole one. One cut inside a quoted cell gives a last row with half a text and no word. Not changed.
- No importer reads JSON.

Tests: `tests/import_cut_file_test.php`.

Related: docs/memory/platform/import-framework.md, docs/memory/platform/import-wordpress.md, docs/memory/platform/import-squarespace.md
