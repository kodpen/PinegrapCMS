---
name: contact-merge-note
description: A contact merge keeps both notes when they differ, one under the other, and says so when they do not fit the column (pg_contact_merge_note())
module: contacts
---

## What happens to two different notes in a contact merge?
- Before, the contact that stays kept its own note (Description) and the other stood only in the Audit Trail's delete line (issue #19148).
- Architect (2026-12-24): both are kept, one under the other; the merge window says it when they do not fit the column, and nothing is cut without a word. Only the note: a second phone and the other columns stay as they are.

Related: docs/memory/core/contact-merge-columns.md, docs/memory/core/contact-merge-hunt.md
