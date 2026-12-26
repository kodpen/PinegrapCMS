---
name: main-menu-counts-kept
description: How the main menu's To ship and out of stock counts are kept for the whole site for a minute: where, the lock nobody waits on, a failed count, a page's queries
module: output
---

## Who counts To ship and out of stock?
- One request a minute for the whole site, behind a named lock nobody waits on. Everybody else draws the last number kept.
