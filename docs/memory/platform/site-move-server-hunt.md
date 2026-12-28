---
name: site-move-server-hunt
description: Bug hunt of a whole site moved to another server, path and address (backup on A, restore on B, the first two days there): how it is tried, what follows by itself, what the owner does by hand
---

## How is a move tried on one machine?
- Server A and server B are two worktrees with their own port, database and `data/config.php`; B has another PHP version, another path and an empty `data/config.php`.
- The backup made on A is laid in B's backups folder and restored by B's installer.

Related: docs/memory/platform/site-moved-address-hunt.md, docs/memory/platform/test-copy-what-goes-out.md, docs/memory/platform/restore-site-key.md
