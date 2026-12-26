---
name: decisions-made-product-352
description: Decisions made, product part 352 (2026-12-25, architect), rules only: a file in the Recycle Bin, the ERP contact search and groups, a record's new address, an unproven account's support request
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-351.md`.
- All of this part is the architect's and is written as rules only (`workflow/access-findings-off-github.md`).

## Who opens a file that lies in the Recycle Bin? (architect, 2026-12-25)
- Whoever could open it where it came from, and the one who deleted it; the bin gives nobody a right. Others see its name, may restore it to its own place or delete it for good, and cannot read it.
- Every way to the content asks the same: preview, thumbnail, download, copy, archive, share link, search, the API and MCP. A row whose place cannot be told is opened by who deleted it and an administrator.

## What does the ERP account form's contact search show a user-role person? (architect, 2026-12-25)
- Details only for the contacts of their groups (`pg_contact_owner_sql()`); every other contact as to a clerk without the contacts right, name and company. The linked contact stays shown in full (owner, 2026-12-22), and linking works for all.

## Who sees a record after its e-mail address is changed? (architect, 2026-12-25)
- Edit Submitted Form names the account that sent the record and offers "This account no longer sees the record", unticked. Ticked: `forms.user_id` goes to the proven account of the new address, else 0, with a log line.
- The API and the assistant have a field for it; a bulk edit and an import never move the sender.

## What does an unproven account read of a support request it sent? (architect, 2026-12-25)
- Its row in My Account (subject as typed, number, state, date) without the signed link, and a sentence that the answers go to the address. The link reaches an unproven account and a guest by mail alone.
- Proving the address opens all of it. A link copied before stays valid, on purpose: the token cannot be taken back for one reader.

## Who may cancel a deleted record's unpaid fee order? (architect, 2026-12-25)
- Whoever may delete the record: the order goes as an effect of the delete (`decisions-made-product-348.md`). Nothing of the order is shown to somebody without the order right.

Related: docs/memory/workflow/decisions-made-product-345.md, docs/memory/workflow/decisions-made-product-349.md
