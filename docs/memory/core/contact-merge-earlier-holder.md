---
name: contact-merge-earlier-holder
description: Merging contacts: which records of the merged number stay where they are (those older than the day its holder got it), how many the question names, the tables without a day, the trail after it
module: contact_merge_move
---

## Which records does a merge move?
- Architect (2026-12-31): the records of the merged number made since the number is its holder's (`contact-number-since.md`). Older ones are not moved. They keep the number and are tied to nobody, and stay so: a contact number is not given out again (`contact-number.md`).
- A number never given again: every record moves, as before.

Related: docs/memory/core/contact-number-since.md, docs/memory/core/contact-holders.md, docs/memory/core/deleted-contact-old-number.md, docs/memory/core/contact-merge-different-names.md
