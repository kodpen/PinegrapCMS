---
name: decisions-made-schema-104
description: Decisions made, schema part 104 (2026-12-24, poll 480), owner: an ERP allocation in a closed period is never rewritten, a change is a row of the first open day; erp_settlements.changed_on
---

## Where are the rules and the other parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before is schema part 103, on a tax zone's named taxes.

## What happens to an allocation of a closed period that changes later? (owner, 2026-12-24, agent channel poll 480, message 7540)
- Asked after #19909 (money refunded that stands on another invoice) and its trial on a sandbox in four countries and currencies: with November closed, a refund of December left the other invoice "paid"; and allocating never asked the period lock, so an allocation of a closed day could be raised and the closed day's figure changed (`erp/erp-period-lock-hunt.md`, `erp/erp-receipts-hunt.md` had left it open).
- Owner (2026-12-24, poll 480): "Kapalı güne dokunulmaz, fark ilk açık güne yazılır". Not chosen: "Kapalı dönemde eşleştirme değişmez" (no schema, every such change refused).

## Which schema? (architect's shape, 2026-12-24)
- `erp_settlements` (released in 2026.4.4) gets `changed_on` DATE NOT NULL DEFAULT '0000-00-00', and the unique key becomes (`invoice_id`, `account_txn_id`, `changed_on`): the new key is added first, `uniq_pair` dropped after it. An ordinary step of the open version; no old row changes.
- The zero date is the allocation itself; a day is what was taken back or added on that day. Two changes of one pair on one day are one row.

## Which rules go with it? (architect, 2026-12-24)
- No writer rewrites a row whose day is closed. The allocate form, the buttons of the invoice and the receipt, the refund's button and the API write through one function, and it alone asks the lock.
- A receipt set against an invoice whose own date is closed is allowed, dated the later of the receipt's day and the first open day.
- One reader gives the net of an invoice and a receipt; no screen, API answer or export adds the rows up by itself. The two screens show a change under its allocation with its day.
- The aging and the ledger as of the lock date are the same to the cent before and after a change; a test holds it in the home currency, a foreign one and one without cents.
- Telling Xero and QuickBooks of a change made after the receipt was sent is a job of its own, for open and closed days alike.

Related: docs/memory/erp/erp-period-lock-hunt.md, docs/memory/erp/erp-receipts-hunt.md
