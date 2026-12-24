---
name: collection-dead-reference
description: A deleted or incomplete record that others still name in a Reference field: what the feed, the head and an address filter print, the count in the delete question and its cost
module: collection_rows
---

## What do the records that named it keep?
- Their stored code. The page, the RSS `<category>` and `articleSection` leave it out (`collection-lists.md`); with every code gone there is no element at all.

## What does ?category=<code> of a deleted category list?
- Nothing, noindex, as a code that never existed. The posts still store the code, so it was an indexed page titled with it (#19063). An address value written as a reference code (`pg_coll_reference_code_shaped()`) that names no complete record closes the "is equal to" filter; another text may be an answer stored before the field pointed at records and is compared as before.

## Where can a reader still meet a code?
- An element bound to the reference field itself (`^^category^^`) and a record page's title taken from one print the stored code, of a living record too: bind "A field of a referenced record" (`collection-references.md`). E-mails: `ui/form-mail-reference-titles.md`. The API gives codes on purpose; staff screens show the code of what is gone.

## How does the question count the records that name the deleted one? (#19063)
- "12 other submitted forms name it in a Reference field: they are not deleted, but they no longer show this name." (`pg_coll_reference_named_note()`; "one of them" for several.) Nobody names it: nothing is added. "Convert Incomplete" asks nothing.
- `pg_coll_reference_named_count()`: by reference code or address name, byte for byte; a record that goes too is not counted; past 1,000 it says "More than 1,000". Asks nothing for a form no Reference field points into.
- One code a row is found by the index on `form_data.data`; only a text box (codes joined by commas) is searched through, by its field.
- Cost, MariaDB 10.11, 100,000 posts each with a pick list and a text box reference: about 85 ms for one category. Submitted Forms with "Delete All Forms" allowed (`mass_deletion`) counts at each draw: all 100,000 on one list 400 ms, 155 before. 20,000 forms that 700 others name: 47 ms. Delete Selected counts as the button is pressed.

Tests: `tests/collections_named_delete_test.php`, `tests/collections_lists_test.php`, `tests/collections_feeds_test.php`. Related: docs/memory/designer/collection-rows-delete-history.md, docs/memory/designer/collection-references.md
