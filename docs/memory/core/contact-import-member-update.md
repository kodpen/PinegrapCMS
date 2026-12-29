---
name: contact-import-member-update
description: Import Contacts, "Update the contacts whose member ID matches": what a row does with no, one or several matches, what an update leaves alone, how known people join the ticked groups
module: contact_import
---

## What does the mode "Update the contacts whose member ID matches" do?
- Owner (2026-12-24): a third import mode, off at first; without it an import is as before. For sites that keep their members in another program and import the same list again.
- `pg_contact_import_member_action()` (pure) decides a row: no member ID or no match makes a new contact; one match updates it; several matches, a contact the user may not edit, a member ID that cannot be read whole (shortened by the spreadsheet, longer than the column) or an unreadable end date skip the row, and the result names it.
- The member ID is compared as sign-in and renewals compare it, by the column's collation. A member ID repeated in the file matches the contact its first row made or corrected: it is written over it, and the result names the row and the earlier line among the skipped ones (`pg_contact_import_member_again_sentence()`, #23279). Before, one ID given to two people replaced the first without a word.
- The result counts updated, created and skipped; the skipped rows are listed first. A file without a Member ID column makes new contacts and a warning says so.

## What does an update write?
- The filled cells only (`pg_contact_import_update_values()`): an empty cell clears nothing, and a cell that cannot be used leaves the stored value and is named. Then what the contact form does on a save (`pg_contact_import_update()`): audit line, waiting mail to the new address, membership group on a restart, affiliate key codes. A code with commissions stays.
- The opt-in is never raised. A clear no in Opt In opts out every contact of the address. An empty cell says nothing, nor does a word that is neither yes nor no: the stored choice stays and the word is named. In a row that makes a contact both leave it opted out and marked as not asked.
- An address that opted out earlier opts out the contact that moves to it; the result counts these.

## Who joins the ticked groups?
- New contacts, updated ones and, in "Only import contacts with unique email addresses", the contact that has the address already: the oldest one the user may edit, unless a contact of the address is in the group.
- An existing contact is not put back into a list its address left (`pg_contact_import_known_joins()`). #19645, #19151.
- A row without an e-mail address is not compared by phone or name; the unique mode's result counts the ones it added.

Related: docs/memory/core/contact-import-opt-in.md, docs/memory/core/contact-import-group-joins.md, docs/memory/core/contact-import-cells.md
