---
name: marketplace-batch-attempt-counted
description: A marketplace batch counts its attempt in the lease, before the call, and the İYS consent push saves its place after each answered row, so a process that ends during the call does not send without end
---

## When does a marketplace batch count its attempt?
- In the lease, before the marketplace is called. The write after the call does not count again.
