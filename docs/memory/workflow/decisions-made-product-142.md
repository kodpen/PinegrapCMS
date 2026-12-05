---
name: decisions-made-product-142
description: Decisions made, product part 142 (2026-12-02): a person with an open privacy request is not erased from Personal data erasure; the request is answered first, an erasure request with "Erase and send"
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. An earlier part: `decisions-made-product-141.md`.

## Is a person with an open privacy request erased? (owner, 2026-12-02, agent channel poll 28, message 392)
- Before: Contacts › Personal data erasure erased the person whatever was open. The erasure replaced the name and the address on the request's row and left it open: it could be neither answered nor refused, its 30 days went on and staff was reminded at 7 and 2 days.
- How it came up: the architect's tour of Personal data erasure and export on dev.pinegrap.com on 2026-12-02, with a person who had one open request.
- The question, with the ways offered: the request is answered first; the erasure runs and closes the request as erased, with no answer to the person; as it is.
- Owner: "Önce başvuru yanıtlansın".
- Decided: the erase screen shows the person's open request, links it and does not erase. An erasure request is done from the request's Answer tab with "Erase and send": the person is told the result and the request closes.
- Architect (2026-12-02), the same rule at the other doors: "Erase and send" waits while the person has another open request that is not an erasure request; the passive contacts retention rule skips a person with an open request; a request whose address is not proven yet holds nothing back and is deleted with the person, so its link opens no request without an address later.
- Architect (2026-12-05, PR #13525, #13566): the hold of "Erase and send" is narrowed to requests that are not erasure requests; the person's other open erasure requests are answered with it, each closed as erased (`core/privacy-erasure-requests-answered-together.md`).
- Not changed: what an erasure deletes and keeps; answered and refused requests, anonymised as before; a request's 30 days and reminders.
- Running sites: the request box is new in the open version (step 11.0.260), so no site holds a request an erasure left open. Nothing stored changes.
- Built in step PC5 of plan privacy-centre-first-use: `core/privacy-request-holds-erasure.md`.

Related: docs/memory/workflow/decisions-made-product-141.md, docs/memory/core/privacy-request-holds-erasure.md, docs/memory/core/privacy-requests.md, docs/memory/core/personal-data-erasure.md
