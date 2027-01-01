---
name: import-file-redirects
description: Content import, 301s from the old addresses of files that are not pictures: which files get one, whether such an address reaches the router on Apache, nginx and IIS, the report
module: importers
---

## Which files keep their old address?
- A file of a WordPress or Squarespace export that is not a picture, by its path on the old site (`pg_import_redirect_file_address()`, pure): `/wp-content/uploads/2025/06/price-list.pdf` (#24217). Before, no file did, a design note and no owner decision (architect, channel message 14527).
- Pictures get none: a site has thousands, and the links to them in the texts are turned (`import-file-links.md`). Nor does a file kept on another host (a CDN), as its visitors do not come with the domain, nor one an earlier import brought in.
- The link leads to the file itself, so it follows a later rename. A name in use is a report line, and a file stored under its old path needs none (`import-redirects.md`).
- The report counts them under Notes (`counted.file_redirects`); the Redirects card counts them with the others.

## Does such an address reach the short links?
- Yes. Tried 2027-01-01 with Apache and the shipped `.htaccess`, and with nginx and the sample of `pg_server_config_default()`: `.pdf`, `.zip`, `.xlsx`, `.css` under a folder that is not there run `router.php`. The IIS rule reads the same (`.*`, neither a file nor a folder), not tried.
- The endings the rules refuse (`.sql`, `.log`; on nginx `.ini` too) answer 403 before the router on nginx and IIS.

Tests: `tests/import_redirect_test.php`.

Related: docs/memory/platform/import-redirects.md, docs/memory/platform/short-link-names.md
