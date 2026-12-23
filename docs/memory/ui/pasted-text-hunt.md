---
name: pasted-text-hunt
description: Bug hunt of text pasted from Word, Google Docs, a web page or an e-mail into the rich text editor and the one-line fields (2026-12-23, #18728): pictures, comments, code, colours, wide tables; what read clean
module: editor
---

## What becomes of text pasted from Word, Google Docs, a web page or an e-mail?
- `assets/js/pg_ckeditor_source.js` cleans it: `onPaste()` (priority 900, after Word's and Google Docs' own clean-up) runs `window.pgCkeditorPasteRules()` over the HTML. It works in every panel field, a visitor's rich text field and a site page in Edit mode.
- Only a paste from outside: text copied inside the editor, and HTML written in Source, is never touched. Undo takes the whole paste back in one step.
- What was left out is said in one notice that stays until closed. Its texts come from `pg_ckeditor_paste_config()` (`includes/fn/editor.php`, `config.pgPaste`); a new thing to report needs its text there.

## Why did a pasted picture vanish with "the server could not respond"?
- `editor_add_file.php` answers with the script of the dialogs' hidden frame, and the paste's upload expects JSON: the file was stored, the picture left the text. `uploadAnswer()` reads the script, address and refusal alike.
- An uploaded picture wider than 320 px goes in with `max-width:100%;height:auto`.

## Which pictures and links are left out?
- Pictures with a `file:`, `cid:` or `blob:` address, or behind a mailbox sign-in (Gmail, Outlook attachments): only the writer saw them. Links to `file:` keep their text.
- A Google Docs picture stays at Google's own address, with a notice that it can disappear.

## What else does the clean-up change?
- Word's comments and tracked deletions do not come in; a struck-out price from a web page stays.
- A paste brings no code of the page it was copied from.
- Near-black and near-white text and a white background are dropped, so the text takes the page's colours; a chosen colour stays. On a kept light background without a text colour, black is written, or a dark page's white text would stand on it.
- A table wider than 320 px becomes `width:100%`, its columns the same shares in percent; a picture wider than that gets `max-width:100%`. Smaller ones keep their size.

## What was tried and is clean?
- Lists, headings, Turkish letters, emoji, curly quotes; plain text (line ends become `<br />`, an empty line a new paragraph); the plain text part of an e-mail (`convert_html_to_text()`); a product group's address name made from a name with a tab, U+00A0 or U+200B.

## What is left?
- Fonts, sizes and Word's blue heading colour (#2f5496) stay as copied. Black table borders stay black on a dark page.
- An editor without upload rights keeps a pasted picture inside the text as `data:`.
- In the plain text part a table cell holding a paragraph takes a line of its own.
- Not tried: a real Word, Google Docs or mail program (the clipboard HTML was written by hand), Safari and Firefox, the share card, price, SKU and phone fields.

Related: docs/memory/ui/rich-text-overview.md, docs/memory/ui/rich-text-editor-output.md, docs/memory/platform/editor-image-upload-refusals.md
