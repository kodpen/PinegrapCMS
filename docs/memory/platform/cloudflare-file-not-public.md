---
name: cloudflare-file-not-public
description: When a file stops being public, its addresses are cleared from the connected Cloudflare cache: when, which addresses, the limit, what the screen says, which writers call it
---

## What is the rule?
- When a file stops being public, its addresses are cleared from the connected Cloudflare cache.
- It counts when a public file, its folder or a folder above it is moved, gets another access control, goes to the Recycle Bin or is deleted, and the file is then not public. From private to public clears nothing.

Related: docs/memory/platform/cloudflare-purge-together.md, docs/memory/platform/cloudflare-connection.md, docs/memory/platform/image-same-address.md
