---
name: assistant-chain-pdfs
description: "The PDFs of the documents a chain of changes made: the PDF link on the result's lines, who sees it, the tick that puts the files in the channel, when they are posted and what is refused"
---

## Which documents of a chain get a "PDF" link?
- The invoice, the delivery note and the shipping label a step made or found (#21955). `ws_change_chain_papers()` in `includes/workspace/change_chain_files.php` reads them for the card; that file is loaded only by the chain's card and its press.
- The link is the document's own screen (`get_erp_invoice_pdf.php`, `get_erp_waybill_pdf.php`, the label's own address), which judges its own right. There is no second road to the file.
- A label the carrier gave as SVG or ZPL is linked with that word.

## What stands there when there is no file?
- A few words: a draft, a purchase invoice, a document Paraşüt keeps, a label not made yet, a label no longer kept.
- A label cancelled since: "This label was cancelled", with no link and no posting (#22547), as the carrier takes no parcel with it. A cancelled invoice or delivery note keeps its link: its PDF carries the cancelled mark.
- A label of a marketplace has no driver of its own; its link stays although the file is gone, for its screen asks the marketplace for it.

## Who sees the link?
- Only a reader who may open the document, and who may read the step's own record: a hidden step carries neither link nor note.

## Who gets the tick "Put the PDFs in this channel"?
- The person who asked, in a channel, while the chain is open and has a step that makes such a document: an order's, a return's invoice or label, an invoice issued or sent as an e-document on its own record (#22547). It is off by default. Not in a task, nor in a talk with an assistant.
- Its line says who will be able to open the files: every member, the whole team in an open channel, the guests too when the channel has any.
- There is no tick where the person may not write, an archived channel among them. A channel closed after the tick was kept is refused at the posting, with its reason.

## When are the files posted?
- When the chain is over: done, or its rest left with "Leave the rest". Only what it made is posted. A stopped chain posts nothing while it stands; its tick is kept for "Try again from here".
- `ws_change_chain_files_post()` asks each right again at that moment, the document's and the channel's. What cannot be posted is said on the card with its reason ("The document of step 1 was not put in the channel: …"); the steps stay applied.
- An SVG label is made a PDF first; a ZPL one is not posted.

## Why is a file never posted twice?
- The first step's `snapshot` holds `chain.files`: `put` (the tick) and `sent` (kind and id of each). A file is marked `sent` before it is sent, under the chain's lock: a request that dies between the two leaves one file out, never two in.

## What are the posted files?
- Ordinary channel files under the answer, one group, in the person's name (`ws_message_send_file_bytes()`): in the storage quota, in the Files tab, deleted like any file. `unattended` keeps them from asking the channel's assistants.
- The name holds the document's number only, and the message has no text, so no name or address reaches a model through it.

Tests: `tests/assistant_chain_files_test.php`.

Related: docs/memory/workspace/assistant-chain-card.md, docs/memory/ui/assistant-chain-card-drawn.md, docs/memory/workspace/assistant-chain-order-documents.md, docs/memory/workspace/workspace-file-groups.md
