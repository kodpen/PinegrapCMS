---
name: bug-hunt-areas-record-files-designed
description: Bug hunt of record uploads on designed pages (includes/record_files.php, 2026-12-05, PR #13648): the four faults fixed, what read clean, what was left and why
---

## Which area and files?
- `includes/record_files.php`: which visitor a public `form_item_view` or `form_list_view` widget lets reach a submitted form's upload in `get_file.php`, and `pg_record_file_anonymous_access()`, which og:image and the RSS enclosure ask (`designer/designer-form-uploads-for-readers.md`, `designer/record-media-field-share-image.md`). PR #13648.

## What was fixed?
- A classic list view whose item view page was deleted (its `form_item_view_pages` row stays): the anonymous answer read the missing page's folder as public, so og:image and the enclosure named an upload `get_file.php` refuses. `pg_record_file_classic_item()` skips a row without a folder, as `get_file.php` does.
- A video poster bound to an upload field printed the file, but the rule read only text, html, src, alt, href and value bindings. `poster` is read now; the test holds the list to `_apply_bindings()`'s renderable props.
- A filter on a collection's reference field with "is (not) equal to" and a value: the widgets look the value up among the target form's records and ask whether a text box's list of codes holds it. The copy compared the raw text, so "is not equal to news" let through a record holding "news, sport" that the page keeps out. It now closes (`pg_record_file_reference_field()`).
- A list filter valued "shown record rows" on another field than `reference_code`, or with another operator than "is equal to", makes the list show nothing; the copy left it out and opened uploads. It closes now.

## What read clean?
- The widget types, `pg_record_file_widget_public()`, the form match, the attachments list rule (`sourceArg` cleaned as `widgets_lists.php` cleans it), the page tree walk, the drafts and recycle bin folders, the detail view pick, the filter SQL per field type, the dynamic values, the `get_file.php` call site and its private cache header.

## What was left?
- A list with "one per submitter" shows only each member's newest record; the rule still opens an older record's upload through that list. The list's feed and the sitemap list those records too, so it was left as they are.
- A list's `max_results` cap is not read either, for the same reason.
- A binding written with the record row's stored name (`form_data.name`) after the field was renamed prints the file, but the rule does not know that name: the file stays closed, never wrongly open.
