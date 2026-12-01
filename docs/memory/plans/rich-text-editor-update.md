---
name: rich-text-editor-update
description: Plan (owner 2026-11-30): CKEditor 4 to its last free version 4.22.1, then the "Previous" editor (TinyMCE 3) leaves the package; RE1 to RE3
priority: 6
---

## What is asked?
- Owner (2026-11-30, the architect's window) asked for a proposal to be examined: "CKEditor 4'ün ücretsiz desteği bitti, bu bir güvenlik borcu" and "eski editör kütüphanelerini yükseltmek". The facts and why CKEditor 5 is not the path: `ui/rich-text-editor-library.md`.
- He decided the same day (`workflow/decisions-made-product-129.md`): the "Previous" editor leaves; what follows CKEditor 4 is the house's own editor, after the launch, no step of this plan (`ui/rich-text-editor-own.md`).
- Priority 6, the architect's: no fault a person meets today; one free fix not taken, and two libraries with no fixes ahead.

## Which rule holds after it?
- The package ships the last free CKEditor 4 (4.22.1): the same plugins, the house's changes carried over.
- The editor calls nobody: `versionCheck` off, so no request to CKSource and no "not secure" notice in the panel or on a site page.
- One rich text editor: no "Editor version" in Site Settings › Appearance, no TinyMCE in the package.
- What was written before reads, edits and saves the same. CKEditor's folder keeps its name; the stamp makes browsers fetch it again (`ui/rich-text-editor-turkish.md`).

## What must it never do?
- Break an embedded map or video: 4.21.0 gives an iframe written with the IFrame dialog a `sandbox` (`config.iframe_attributes`). RE1 sets what today's embeds need and names it in its PR.
- Lose a change the house made in CKEditor's folder (the Turkish texts, the skin, a plugin's file): RE1 lists them first.
- Add a plugin, take one away or change a toolbar.
- Change what is stored, or the schema: text written with TinyMCE stays as it is, and the `page_editor_version` column stays, read no more.

## Which steps? (each waits for the one before it; a library folder's change is one PR above the size figure, said in its body)
- RE1 (M) 4.22.1: the house's changes listed (the shipped folder against an unchanged 4.20.0 build of `build-config.js`), a 4.22.1 build of the same plugins with them carried over, `versionCheck` off, `iframe_attributes` set, the files the new build no longer has on the Clean Up list. A build that cannot be had in the session is said in the PR, never replaced by hand-edited files.

- RE2 (M) after RE1, the "Previous" editor leaves: "Editor version" leaves the Rich-text editor row (the tool switches and the spell checker stay); `get_wysiwyg_editor_code()` and the thirteen files that name TinyMCE or `page_editor_version` draw and read the current editor only; `assets/lib/tiny_mce_3_5_10/` leaves the package, onto the Clean Up list and the retired files' list (`waf/security-scan-retired-files.md`).

- RE3 (S) close-out after RE2: the facts to `ui/rich-text-editor-library.md` and `ui/settings-appearance.md`, `ui/ai-write-tinymce.md` deleted, this file deleted.

## What does each step open on its sandbox?
- RE1: a page region in Edit mode (inline), a product's Full Description, Source view, the Link, Image, Table and IFrame dialogs, a paste from Word, the Turkish texts; the browser's network list shows no request to another host.
- RE2: a site set to "Previous" before the step: a product's Full Description and a form record's rich text field open in the current editor with their text and save it unchanged; Write with AI on both.

## What is not covered?
- CodeMirror 5: gone from the package (`ui/rich-text-editor-library.md`).
- Dropping the `page_editor_version` column: a schema change, not asked.

Related: docs/memory/ui/rich-text-editor-library.md, docs/memory/ui/ai-write-tinymce.md, docs/memory/ui/settings-appearance.md
