---
name: privacy-erase-after-information-answer
description: Erasing a person right after their information request was answered withdraws the download link just sent (#13111); open product question, behaviour unchanged until answered
module: privacy
---

## What happens today?
- A person asks for a copy of their data and for its erasure. The erasure request's Gather stops while the information request is open (`core/privacy-request-holds-erasure.md`), so staff answers the information request first and the person gets the 7-day link (`core/privacy-request-export-link.md`).
- Staff then presses "Erase and send": `_pg_privacy_erase_apply_privacy_requests()` (`includes/fn/privacy.php`) deletes the export file of every answered request of the person, so the link answers 410 before it could be downloaded. The Answer tab says nothing about it.

## Is it decided?
- Not yet: it changes a decided flow (`workflow/decisions-made-product-142.md`), so it went to the architect as a decision question in the PR of #13111.
- Ways offered: hold "Erase and send" while an information answer's link works and was not downloaded; warn on the Answer tab and erase as now; keep it as is.
- Until it is answered the behaviour above stands; the answer replaces this file.

## Anything near it?
- Two open erasure requests of one person (the form sent twice) hold each other; the only way out is Refuse, which mails a refusal (#13111, same question).

Related: docs/memory/core/privacy-request-holds-erasure.md, docs/memory/core/privacy-request-export-link.md, docs/memory/core/privacy-request-answer.md
