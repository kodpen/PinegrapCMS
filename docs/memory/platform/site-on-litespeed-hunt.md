---
name: site-on-litespeed-hunt
description: The site on LiteSpeed with lsphp, at the root and in a subfolder (2027-01-01): what was fixed, what read clean, what was left, how the server is set up again
---

## Which LiteSpeed is it about?
- OpenLiteSpeed takes only the rewrite rules of a `.htaccess`, and reads them at a restart; LiteSpeed Enterprise, which shared hosts run, reads Apache's directives at once. Each finding says which of the two it is about.

Related: docs/memory/platform/server-config-web-root-rules.md, docs/memory/platform/host-403-after-burst.md
