---
name: decisions-made-product-321
description: Decisions made, product part 321 (2026-12-23): a contact that starts not subscribed because nobody asked is marked, and only a given no counts as a refusal of its address
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-320.md`.

## Is a contact nobody asked a refusal of its address? (owner, 2026-12-23, agent channel poll 400, message 6391)
- Why asked: since `decisions-made-product-239.md` a contact made where nobody asked starts at `opt_in = 0`. The same 0 is a person's no, and a no follows its address to every contact of it, so a new unasked contact could unsubscribe a subscriber (#18841).
- Owner (2026-12-23): "İşaret eklensin, sorulmamış olan hayır sayılmasın". Not chosen: every answer written to the consent log and read from there; as before.
- A contact started at 0 unasked carries a mark (`decisions-made-schema-91.md`). Only a given no, a 0 without the mark, is a refusal of the address: it alone follows the address in `pg_email_keep_opt_out()`.
- Every write that answers clears the mark: the person, staff, the API, an import; on every contact of the address when the answer is written to all.
- Who is mailed does not change: only `opt_in = 1`. A contact that is there at the update keeps counting as a given no.

## What are the architect's settlings, not his words?
- Edit Contact says in a quiet line "This person has not been asked yet." İYS and the consent log are unchanged.
- An import with no Opt In column and its switch off marks the contact. A file with the column answers for each row; an empty cell is no answer and marks the new contact (`decisions-made-product-281.md`).
- `POST /customers` without `opt_in` marks the customer too, and a shop import whose file says nothing on consent writes no log row (architect, 2026-12-24, #19902, #19805).
- Merging duplicates: a given no wins; else a subscriber wins and the result is subscribed; only marked ones stay marked.
- MailChimp: an address is reported as unsubscribed only on a given no with no subscriber. An address reported before the update stays as it is in the audience.

Related: docs/memory/workflow/decisions-made-schema-91.md, docs/memory/core/new-contact-keeps-opt-out.md, docs/memory/core/opt-in-not-asked.md
