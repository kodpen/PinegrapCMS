---
name: erasure-workspace-stays
description: What a personal data erasure leaves in the Workspace and says on "What stays in the Workspace": conversations, customer notes, boards, shared changes, flow results, places that tag the contact
module: privacy_ws_records
---

## What stays?
- The conversation: what people and assistants wrote.
- What cannot be told from other people's is said on the screen where the site has such a record (`pg_privacy_ws_left()`): waiting "new contact" changes, the shared words of a bulk change, results of ended flow runs (30 days), assistants' notes; sent e-mails always.
- Architect (2026-12-26): the notes and the boards staff keep, imported ones too, are free text. They stay as they are and are never searched for the name or the address, as e-mail, SMS and WhatsApp conversations are not (`workflow/decisions-made-product-394.md`). The same list says one sentence for the notes and boards and one for the conversations, where the site has any; the notes the erasure itself deletes do not count.
- What was typed or imported into a Data table's cells (a members' register with name and IBAN) stays: only cells that link to the person are emptied. Rows that hold the full name in one cell, the e-mail address or the number are listed under "Where the name may still stand" (#23279), and the sentence on what stays says so (#23408).
- The list says so where such a row stays, one in the bin too (`_pg_privacy_ws_typed_rows()`, #23171). Before, a register kept the name after "The person has been erased." and no screen said it.
- The tag stays as a number (`ws_refs`); it reads "Deleted record" and has no link.
- Merging two contacts moves the changes to the kept one (`pg_contact_holders()`); only an erasure empties them.

## How does staff find what stays?
- "What stays in the Workspace" on the result of "Erase personal data", and the answer of an erasure request, list what tags the contact, up to 200 of a kind.
- A place is listed only for a reader who may open it (`ws_record_refs()`): Workspace right, private channels and closed mailboxes included. The erasure's audit entry keeps the count alone.
- The system's own emptied line is not listed.
- Tags are read before the contact goes.

## When and where is a sentence shown?
- `pg_privacy_ws_left()` asks for one row of each kind, never a count; `pg_privacy_ws_left_texts()` holds the words. The card stands under the dry run, on the result and on a request's Answer tab, so the same sentence warns before the erasure and tells after it.
- The conversations' sentence is left out when the person's own were found (`ws_conversations` of the scope): "Where the name may still stand" says it then.
- No API answer runs or describes an erasure, so there is no field for these.

Related: core/erasure-workspace-copies.md, core/personal-data-erasure.md
