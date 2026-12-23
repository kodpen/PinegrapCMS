---
name: decisions-made-product-289
description: Decisions made, product part 289 (2026-12-22/23, owner polls 363, 364, 366): which Data table row a deleted submission takes, a typed name as a signature, a restored copy gets a warning only
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-288.md`.

## Which Data table row does a deleted submission take with it? (owner, 2026-12-22, agent channel poll 363, message 5453)
- Follows `decisions-made-product-279.md`: a flow copies a form's answers into a Data table, and the row that carries the submission's link is deleted with the submission (retention rule or a person's erasure).
- Asked: a row the team typed by hand, to which somebody later linked the same submission. The table did not keep who added a row.
- Owner (2026-12-22): "Yalnız akışın eklediği satır silinsin".
- Deleted: a row the flow step "Add a row to a table" wrote, whose link cell names the deleted submission; its copy in the table's bin too. A row a person added stays, linked or not.
- The erasure's summary and export count, by table, the rows deleted and the rows "linked but kept"; the retention job writes its count to the Site Log.
- The mark that tells the two apart is a column (`decisions-made-schema-82.md`); it is not shown in the API or in webhooks.
- Plan step FD6 of `plans/features-merged.md` builds it.

## May a visitor sign a form by typing their name? (owner, 2026-12-23, agent channel poll 364, message 5486)
- Before: the signature field (`designer/signature-field-evidence.md`) was drawn with a mouse or a finger only; a visitor using a keyboard or a screen reader could not fill it, so a required one stopped the form.
- Owner (2026-12-23): "Evet, adını yazarak da imzalayabilsin". Not chosen: a setting per field that a form's owner switches on; staying as it was.
- Every signature field offers "type your name instead" beside the drawing, with no setting. The visitor may go back and forth; a required field is filled by either.
- The server draws the picture from the typed name; the browser sends the name only.
- The record is kept as for a drawn one: time, address, document hash, image hash, seal.
- Architect (2026-12-23): no column. That it was typed, and the name, are kept in the record's `strokes`, which `pg_signature_seal()` already covers, so the seal is unchanged and older records verify as before.
- Every place that shows a signature (the record, the signed document, the receipt) says it was typed, not drawn. It is still never called equal to a wet signature.

## What happens when a live site's backup is restored onto another address? (owner, 2026-12-23, agent channel poll 366, message 5532)
- Tried on a sandbox: the encryption key does not travel with a backup, so the copy cannot charge cards, send SMS or WhatsApp, reach marketplaces, e-documents or İYS, or send through a mailbox. It still sends queued e-mail through the server's own mail, push notifications, webhooks and IndexNow, and search engines may list it. With `data/config.php` copied by hand everything runs.
- Owner (2026-12-23): "Yalnız uyarı". Not chosen: a "this is a copy" state that holds outside work until an administrator ends it.
- The restore's result screen and General settings list what this copy still sends, each with the link to the screen that switches it off. The list is worked out: only what is on and can run on this copy.
- The warning in General settings stays until somebody acknowledges it (`config_text`, no column). Nothing is switched off or held by the software.

Related: docs/memory/workflow/decisions-made-product-279.md, docs/memory/workflow/decisions-made-schema-82.md, docs/memory/designer/signature-field-evidence.md, docs/memory/platform/restore-keeps-site-state.md
