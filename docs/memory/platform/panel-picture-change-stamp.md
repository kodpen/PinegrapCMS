---
name: panel-picture-change-stamp
description: A panel picture drawn by a file's own address carries its change stamp (?v=, pg_file_stamped_address()), so a picture saved again under its name shows at once (#8913)
module: contacts
---

## What is the rule?
- A picture the panel draws by a file's own address (`PATH` + name) carries the file's change time: `pg_file_stamped_address($base, $name, $timestamp)` (`includes/fn/contacts.php`, pure) gives `<base><name>?v=<files.timestamp>`, bare when the stamp is 0 or missing. `get_file.php` ignores `v`.
- A contact's picture on a single-record screen: `pg_contact_picture_address($file_id)` (one query, '' for no files row, as `pg_contact_picture_name()`).

## Why?
- Owner (2026-11-12, #8882): a GIF made in the Artifact Canvas was his profile picture; saved again, the header showed the old pixels for three days, after a site cache reset, an emptied browser cache and Ctrl+F5, while the File Manager showed the new ones.
- A canvas Replace save writes over the same file (same id and name) and sets `files.timestamp` (`pg_image_editor_api()`, `ui/image-editor-versions.md`); `get_file.php` answers a picture `public, max-age=604800`, so the browser and any edge cache before the site may keep it a week under an address that never changed. The site's cache reset purges neither.
- The panel's service worker (`sw.js`) answers only page loads and keeps no picture: nothing of the site's own needs dropping on a save (PF2 of the plan was skipped).

## What when a file is written twice within one second?
- `files.timestamp` counts whole seconds, so a canvas attached blank and drawn in the same second kept its `?v=` and its card stayed white for a week. A picture written over sets it with `pg_file_next_stamp_sql()` (`includes/fn/contacts.php`): now, or one more than the stored value when that is not behind it. The stamp moves at every save and never at a read, so the browser's copy keeps working.
- A new `UPDATE files` that follows new bytes of a picture uses it, never `timestamp = UNIX_TIMESTAMP()`; `tests/file_stamped_address_test.php` lists the writers. The value may stand a second ahead of the clock.
- The File Manager's picture menu had this for itself (`pg_picture_file_next_version()`).

## Where is it used?
- Faces: the header (`output.php`, the signed-in person), the Workspace (`ws_avatar_url()`, `ws_people_select()` reads `image_file_timestamp`), chat (`pg_chat_avatar_src()` and its three queries), the dashboard's Who is online widget (`widget_4.php`), the site account widgets (`widgets_account.php`, `^^avatar_url^^` of the account widget in `widgets.php`).
- Contact pictures: the contacts list (`pg_contact_list_rows()` reads the stamps with the names), Edit Contact, Edit User's identity photo, the order view, the "Connected records" card.
- Product and design pictures drawn by name: `pg_file_page_address($name)` (`asset_version.php`, the file's change time from the disk): the panel search, the product picker, All Design Files, Pick Wave, a task's product, Workspace pins, Marketplace Products.
- Also the packing screen (`pack.php`), the File Manager's product and group cards (`includes/explorer/catalog.php`) and the image cell of the product lists with the pictures it opens (`pg_product_image_cell_content()`, #18525), the variant sets list, the lines of View Order. A new place that draws a file by its address adds the stamp the same way.

Tests: `tests/file_stamped_address_test.php`, `tests/contact_picture_fallback_test.php`. Related: image-same-address.md, image-panel-thumbnails.md
