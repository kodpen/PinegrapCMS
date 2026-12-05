---
name: decisions-made-product-165
description: Decisions made, product part 165 (2026-12-05): a person's erasure waits while the download link of their information answer still works and was not downloaded
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-164.md`.

## Does an erasure wait for the download link of an information answer? (owner, 2026-12-05, agent channel poll 48, message 575)
- Asked for issue #13111 (PR #13525). A person sent an information request and an erasure request; the information request is answered first (`decisions-made-product-142.md`) and the person gets the link valid 7 days. "Erase and send" right after deleted the export file, so the link ended before the person could download their data.
- Owner: "Bağlantı canlıyken silme beklesin". Not chosen: warn on the Answer tab and erase as now; keep it as it is.
- Decided: while an answered information request of the person has a link that still works and has not been downloaded, "Erase and send" and Contacts › Personal data erasure stop with a warning as an open request gives ("Not downloaded yet, works until …") and a link to that request.
- The hold lifts by itself once the link is downloaded or ends (7 days at most). Staff who will not wait presses "Withdraw the link" on that request and erases at once.

## What are the architect's readings, not his words?
- "Downloaded" is what the request's drawer already shows (`pg_privacy_link_state()`, the audit lines since the last link): no column is added, and a mail scanner opening the link counts as a download, as it does there.
- The hold is in the engine, as the open request's is: no door erases past it, the dry run says so too, and the passive contacts rule skips such a person.
- A link sent again ("Send a new link") starts the wait again for its own 7 days.
- An open erasure request does not hold another erasure request of the same person: "Erase and send" on one erases once and closes each as erased (architect, 2026-12-05, PR #13525).

Related: docs/memory/workflow/decisions-made-product-142.md, docs/memory/core/privacy-request-holds-erasure.md, docs/memory/core/privacy-request-export-link.md
