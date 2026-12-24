---
name: contact-merge-note
description: A contact merge keeps every different note (Description), one under the other; notes that do not fit the column leave the group unmerged, with a notice (pg_contact_merge_note())
module: contacts
---

## What happens to two different notes in a contact merge?
- Before, the contact that stays kept its own note (Description) and the other stood only in the Audit Trail's delete line (issue #19148, PR #19647).
- Architect (2026-12-24): both are kept, one under the other; the merge window says it when they do not fit the column, and nothing is cut without a word. Only the note: a second phone and the other columns stay as they are.
- `pg_contact_merge_note()` (pure): the note of the contact that stays first, then the merged ones, newest first, a blank line between. A note that stands in another one already is not written twice, whatever its line ends; a note nothing is added to stays as typed.
- Both merge screens and both branches of `merge_contacts()` get it through `pg_contact_merge_columns()`.

## What when they do not fit?
- `pg_contact_merge_refused()` answers `note` and the group is left as it is: the notice counts it and asks to shorten one of the notes. A merge that cut or dropped a note would lose it.
- `pg_contact_merge_note_too_long()` counts as the column does: bytes in a TEXT, letters in a VARCHAR, by the type it has on this site (`longtext` on a new install, where it never happens).

## What does the merge window say?
- The question of Merge and of Merge Selected (All Duplicate Contacts) ends with "Different notes (Description) of one person are all kept, one under the other."

Tests: `tests/contact_merge_fill_test.php`.

Related: docs/memory/core/contact-merge-columns.md, docs/memory/core/contact-merge-refused.md, docs/memory/core/contact-merge-hunt.md
