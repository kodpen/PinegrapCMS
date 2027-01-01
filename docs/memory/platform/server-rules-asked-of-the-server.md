---
name: server-rules-asked-of-the-server
description: System Status asks the web server itself whether the rules of the web root run (they run, they do not run, could not be asked); the leftovers rule as a RewriteRule and the noabort rule for LiteSpeed
---

## How does System Status know that the rules run?
- It asks the site's own address for harmless files the rules refuse; the file's text alone does not say that the server follows it.

Related: docs/memory/platform/server-config-web-root-rules.md
