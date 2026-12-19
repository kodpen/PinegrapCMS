---
name: explorer-item-address
description: Files sends an item's url as PATH plus encode_url_path() of the stored name (pg_explorer_item_address()); the stored name, never the url, goes back to the server (#16862)
---

# A file's address on the Files screen

## How is an item's `url` built?

`pg_explorer_item_address(PATH, $name)` in `view_folder_and_files_f.php`:
`PATH . encode_url_path($name)`. The file list (`pg_explorer_file_payload()`),
the page list (`pg_explorer_page_payload()`) and the Artifact Canvas door of
a presentation (`pg_explorer_office_canvas_door()`) all use it. A new place
that sends a file address to Files uses it too, never `PATH . $row['name']`.

## Why encoded?

Before #16862 the `url` was the raw stored name. A `#` cut the address (the
thumbnail of `clip test #2 100%.png` asked for `/clip%20test%20` and got
404), a `%` read as an escape, and brackets or a space only worked because
the browser forgave them. Every use in the script took the url as is: the
tile's `thumbUrl()`, `imageUrl()`, Quick Look, Open in a new tab, Copy address
(full, site path, HTML `<img>`), download (`originalUrl()`), the image
editor's clip and design file fetches.

## What does the script do with it?

It uses `item.url` as a finished address: it appends a query (`?v=`, `w=`,
`f=original`, `pg_preview=1`) and never encodes or decodes it again. Copy
address gives the encoded address, which opens the file.

## What goes back to the server?

The stored name (`item.name`) or the id: rename, move, delete, Where used.
Never the `url`, and never a name decoded from it.

## What is left outside Files?

`includes/panel/designer.php` (around line 2001) still sends
`OUTPUT_PATH . $df_name` for a design file; not part of #16862.
