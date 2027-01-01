---
name: file-manager-address-refused
description: A file whose extension the web server's own rule refuses (.log, .sql, .bak, .dist, .orig…) is accepted by the File Manager, which says it does not open at its own address; where the list comes from
---

## Why does an uploaded .log or .sql file answer 403 at its address?
- The leftovers rule of the web root (`includes/server_config.php`, block `hidden`) refuses the extension alone, before the router is asked. It protects a dump or a log left in the web root and is not loosened.

Related: docs/memory/platform/server-config-web-root-rules.md
