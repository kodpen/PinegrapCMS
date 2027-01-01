---
name: file-manager-address-refused
description: A .log, .sql, .bak, .env, .dist or .orig file is accepted by the File Manager, which says it does not open at its own address (the server answers 403); the one list behind rule and notice
---

## Why does an uploaded .log or .sql file answer 403 at its address?
- The leftovers rule of the web root (`includes/server_config.php`, block `hidden`) refuses the extension alone, before the router is asked. It protects a dump or a log left in the web root.
- Architect (2027-01-01, #24252): the rule is not loosened and the upload is not refused; the File Manager says it. Making an exception for uploaded files is a difference the three servers cannot keep alike (IIS's `fileExtensions` cannot ask whether the file exists).

## Where is the list?
- `pg_server_config_refused_extensions($server)`: the rule of all three servers is written from it and the File Manager asks it. Nine extensions on Apache and nginx; IIS has four (sql, bak, log, env). Add one there alone; `tests/file_address_refused_test.php` holds the written lines.
- OpenLiteSpeed refuses them by the `leftovers` rule, once it has read it (`server-config-litespeed.md`).
- Capitals: nginx 1.24 and Apache 2.4.58 on Linux compare with case, so `/notes.LOG` reaches the router and opens (tried 2027-01-01). IIS and a server on Windows compare without (`pg_server_config_refuses_any_case()`; read, not tried).
- `?f=original` (Download) is refused like the plain address. `.ini` cannot be uploaded at all (`pg_blocked_upload_extensions()`).

## Where does the File Manager say it?
- Upload window: one line an extension above the picked files. After the upload: on the file's line in the notice; files with the same sentence share one line.
- Details and the file window: the sentence stands in place of the address; Copy address, Download and Open in new tab are left out of the details.
- Menu, toolbar, Quick Look and file window: Open, Download and Copy address say the sentence instead of leading to the 403. Copying several addresses leaves these out.
- Rename, Bulk Rename, Save in the file window and Extract here say it when a file gets such a name.
- The screen's JavaScript reads the list printed by the page (`ADDRESS_REFUSED` in `view_folders.php`).

## What is not covered?
- An Apache or IIS site whose file lacks the rule, or an nginx whose sample was never pasted, opens such a file although the notice says otherwise: the notice follows the rule as written, not the site's file.
- The file pickers outside the File Manager and the `url` field of the API's files answers give the address without a word.
- A text log is still read and changed in the file window; Compress makes a `.zip` that downloads.

Related: docs/memory/platform/server-config-web-root-rules.md, docs/memory/ui/explorer-item-address.md
