---
name: privacy-erasure-can-be-finished
description: A personal data erasure runs each section on its own, says which one is left and is finished with "Finish the erasure"; the last mark, the state in config_text, the audit lines, retention rules
module: privacy
---

## What happens when a section of an erasure cannot be done?
- The sections beside it run all the same; the erasure is then unfinished, never done, and names the section by its label, without the person's data.
- What the person is found by (contact, account, orders, submissions and whatever else `pg_privacy_erase_scope()` reads) is erased only when every other section is done, so "Finish the erasure" finds the person again.

Related: docs/memory/core/personal-data-erasure.md, docs/memory/core/privacy-request-holds-erasure.md, docs/memory/core/privacy-request-answer.md, docs/memory/core/privacy-retention-rules.md
