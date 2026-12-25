---
name: decisions-made-product-381
description: Decisions made, product part 381 (2026-12-25, architect), rules only: a payer's link, erasure and public addresses, recipients on others' orders, a left-behind folder, a payment let go
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-380.md`.
- All of this part is the architect's and is written as rules only (`workflow/access-findings-off-github.md`).

## How long does a payer's signed link give what was paid for? (architect, 2026-12-25)
- The paid days count from the day the link is used. The link has no end date; it is void once the payment is recorded anew, the address is changed, the form is deleted or the order is cancelled or refunded in full. It gives once, to the proven account. A membership waits for the link as a folder's access does.
- It is used up where the row's end date already reaches the paid days counted from the payment's day; days given by hand, or given and removed again, still leave the paid days.

## What does an erasure do to a paper's public address? (architect, 2026-12-25)
- It takes out of use every address that opens a paper of the person without a sign-in: an invoice's by `erp_invoice_public_link_revoke()`, a return invoice's, a quote's links, a delivery note's. The old address answers as any unknown one. The paper stays for staff, and an address staff make later is their own act.
- The dry run and the audit line count those addresses. The kept PDFs are listed as "stays by law".

## What do the erasure and export screens say of other people's orders? (architect, 2026-12-25, #20736)
- Both name, as a count with a link, the orders of others whose recipient has the person's name together with their phone number or full address; never the name alone. Staff tick which are the person; nothing is ticked by itself.
- A ticked recipient gets the replacement the person's own orders get, only on an order that has arrived or is cancelled; one still on its way keeps the recipient and says so. The export's file stays as decided.

## Which edges of a left-behind folder are closed? (architect, 2026-12-25, after #20775)
- It is moved only by who may open its files, emptied folders and the Recycle Bin included, by one function for the File Manager and the external API.
- The author's kept right is read only on a note's folder; on a left channel's, direct message's or assistant talk's folder no right opens anything. Every deletion that leaves a folder removes the other people's rights in the same transaction and makes the folder private.
- 9999-12-31 is the software's own mark and is never taken as a typed end on any folder; the refusal says to leave the end empty. The rule it adds to: `platform/deleted-place-keeps-file-rule.md`.

## For which payment is money taken? (architect, 2026-12-25, #20777)
- Only by a return or a notice whose reference is the order's own current one, for every driver. Opening a cart after its payment ran out lets go of that payment. A stale return captures nothing and says so; a late notice for a let-go payment never pays the order, is given back where the driver can, and staff get one line.
- The owner's PayTR rule (`decisions-made-product-234.md`) stands: an earlier attempt completes the order while it still holds an attempt of that run; after a let-go none does.
- A payment runs out after 35 minutes (`includes/payments/driver.php`), a PayTR frame stays open 30 (`timeout_limit`, `includes/payments/paytr.php`): whoever changes one reads the other (confirmed 1, 2026-12-25).
- The old PayPal Express Checkout writes its token when the payment starts, and its return asks the same function. Clean Up deletes let-go rows after 30 days; a later notice is handled as before.

Related: docs/memory/platform/deleted-place-keeps-file-rule.md, docs/memory/core/personal-data-erasure.md, docs/memory/workflow/decisions-made-product-234.md
