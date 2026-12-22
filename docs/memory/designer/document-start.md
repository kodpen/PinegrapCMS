---
name: document-start
description: The "From a document" start as built (FD3): where it opens, the form, the rows and their kind list, Build the page, designer_document.php, the pictures, the files, the cost
module: document_start
---

## Where does it open?
- The New design window's row "From a document" ("A text or a Word file"), after Canva, before ZIP file (`pg_designer_start_kinds()`); its pane's `data-part="document"` loads `designer_document.js` on first choice.
- In the designer: the command palette's "Page from a document", only on an empty page with full access (`_sdDocumentReady()`), opens the same form in the designer's own window (part `document`).
- The empty canvas's third card "From a document" shows while `_sdDocumentReady()` and calls `_sdDocumentOpen()`.

## How are the form and the rows put together?
- `PGDocumentRows.mount({box, foot, texts, reader, …})` draws both, in the home pane and the editor alike; the texts come from `pg_document_start_texts()` (the pane's `data-texts`, or `designer_document.php?texts=1` for the editor).
- The form: the box "The text", the drop place with "Choose a file" and "From the file manager" (picker kind `document`: docx, md, txt, role 2), one source at a time (the late answer of a file taken away is dropped), "Read" grey until there is text or a file. A paste is read in the browser, a file by `designer_document.php`; a file id only when the picker offers it (`pg_document_start_file_condition()`).
- The rows: kind list, heading over the words' beginning, the count (items only), an arrow opening the words as fields (a list kind's words around its items too), a cross ("Bring back" once left out), a handle (drag or arrow keys, read out). Counts of one use the texts under `one` (`counted()`). An unsure row shows the amber "?" and the reason until a kind is chosen; "Build the page" never waits for it.
- The kind list offers only `PGDocumentReader.fits(paragraphs, section)`: the row's kind, the other readings of its words, then text. An unsure row lists the reader's options under "It could be", the rest under "Something else".
- "Back" keeps the text or file and the rows; "Read" after a change warns first and reads on the second press.

## What does "Build the page" do?
- In the New design window: the rows go to this tab's `sessionStorage` (`pg_document_build`), the start questions are asked (`window.sdStartAsk`), and `add_system_style.php?framework=bootstrap5&start=document` opens; the editor (`sdDesign.startDocument`) runs the part's `auto()`, which builds once into the empty first page.
- In the editor window: the sections are put on the page at once, one undo step (`_sdDocumentHost().insert`).
- `PGDocumentPage.build(rows, {make, node, src})` (builder from part `sketchbuild`): intro, text, cards, picture and gallery through `PGSketchBuilder` (`sketch-builder.md`); figures `stats-counter`, questions `faq-twocol`; testimonial, table, prices and contact plain Bootstrap 5 sections. Every section wears `var(--pg-var-space-section, 3rem)`.
- The words fill the starters' columns, samples and hero buttons out; a headless starter gets the heading over its row; a Text's pictures stand among its paragraphs. A list kind's words around its items are paragraphs over or under the item row; the intro's picture fills `hero-split`, else a picture section under it (#11792, `document-to-page.md`).

## Where do a Word document's pictures go?
- `designer_document.php` keeps a document with pictures in `data/temp/documents/<token>.docx` (per session, 3 at most, swept after 6 h), answering the pictures without their package part.
- At build time the editor posts `keep` with the numbers the page places (`PGDocumentPage.pictures()`: every picture of a kept row, the intro's too); `pg_document_start_store()` writes each to the file manager's top folder and answers `n => address`. A pasted text's own picture address is used only when it is `http(s)://` or `/…`.

## What did it cost, and where is it tested?
- `tests/document_start_test.php` , `tests/document_rows_dom_test.php` (the rows mounted in Node), `tests/document_reader_test.php`.
