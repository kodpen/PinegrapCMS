---
name: interior-designer-other-half-hunt
description: "Bug hunt (#23087, 2026-12-28) of the other half of an interior designer's flat: the enquiry with phone photos, a mood board on the canvas, two people's hours billed, later invoices, the finished flat's page"
---

## What was walked?
- An enquiry with phone photos, a mood board on the Artifact Canvas from eight photos in two versions, hours at two rates made into an invoice draft, the project's later invoices, the page of the finished flat. The approval, the offer and the purchases were walked in #22996.

## What was fixed?
- The hours of an issued invoice said they could be freed by deleting it: `workspace-api-task-time.md`, `hours-draft-customer-text-and-tie.md`.
- The channel's time card opened an issued invoice on the draft's page: it opens the invoice itself.
- The canvas refused a HEIC photo without a way out, or dropped it in silence: `ui/image-editor-drop-frames-hunt.md`.
- Several pictures chosen or pasted at once lay exactly on each other on the canvas: `ui/image-editor-drop.md`.
- A phone's photo became a PNG on the canvas: eight weighed 77 MB, the server refused the save and the canvas gave no reason. They stay JPEG (14 MB) and a refusal for size says so: `ui/image-editor-canvas-save.md`.
- "Edited · 1 earlier version" stood half the feed away from its picture: `workspace-file-edits-hunt.md`.
- Import and Data were bare icons in the "…" menu of the canvas on a phone: `ui/document-head-slot-in-menu.md`.

## What read clean?
- The enquiry form (HEIC and a too large file refused with a reason, the other fields kept), its mail, the panel's entry, its Workspace drawer, the share into a channel, the site's list of requests.
- The board's second version: the owner's edit replaces the file and keeps the earlier one, a colleague's edit is sent as a copy that names its source.
- An hour corrected or added after the draft; the second invoice; the account page and the customer's balance.
- The project page at 1440 and 390: photos in the order given, turned photos upright, small copies by width, no sideways scroll. "Delete File" takes the photo and its small copies off at once (404); restoring the earlier version says that its file is gone; a project without its first photo shows the placeholder.

## What is left as it is?
- All photos of a project carry the project's name as alt text: the design template binds it, there is no field for a photo's own words.
- An approval is about a record, not about one version of a file: changing the board after the approval does not reopen it.
- Billing a quote in stages, a down payment invoice, a project on an ERP invoice and a margin per job are not features.
- A colleague without the right to forms sees a shared entry as its kind only.

## What was not walked?
- A floor plan drawn by hand, a comment on the board by the client as a guest, the third invoice's payment and the statement as PDF.
