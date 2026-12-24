---
name: submission-sent-over-ipv6
description: Whose a submission without visitor address and contact is (IPv6, or entered in the panel): erasure and export ask one rule; a staff account's are named, not erased (#19681)
module: privacy
---

## Why does a submission from the site have no address?
- `forms.ip_address` is filled with `IFNULL(INET_ATON(?), 0)`, which knows IPv4 only: a visitor on IPv6 is stored as 0, as a record entered in the panel or imported is.

Related: docs/memory/core/personal-data-erasure.md, docs/memory/core/personal-data-export.md
