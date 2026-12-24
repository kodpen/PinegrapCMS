---
name: site-key-at-the-update
description: Every site has its own ENCRYPTION_KEY: the update sets one where none is, a new installation never ends without one, and an existing key is never changed by either
module: encryption_key
---

## When does a site get its key?
- Every site has its own key (`ENCRYPTION_KEY` in `data/config.php`); the update sets one where none is. A key that is there is never changed by an update.
- A new installation never ends without a key.

Related: docs/memory/platform/encryption-key-config-write.md, docs/memory/platform/encryption-key-reseal-registry.md
