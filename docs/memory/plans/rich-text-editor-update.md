---
name: rich-text-editor-update
description: Plan (architect 2026-11-30, from a proposal the owner asked to be examined): CKEditor 4 to its last free version 4.22.1, then a census of the editors and of what could follow; RE1 to RE3
priority: 6
---

## What is asked?
- Owner (2026-11-30, the architect's window) asked for a proposal to be examined: "CKEditor 4'ün ücretsiz desteği bitti, bu bir güvenlik borcu" and "eski editör kütüphanelerini yükseltmek". His own words on it, the facts and why CKEditor 5 is not the path: `ui/rich-text-editor-library.md`.
- Priority 6, the architect's: no fault a person meets today; one free fix not taken, and a library with no fixes ahead.

## Which rule holds after it?
- The package ships the last free CKEditor 4 (4.22.1): the same plugins, the house's changes carried over.
- The editor calls nobody: `versionCheck` off, so no request to CKSource and no "not secure" notice in the panel or on a site page.
- What was written before reads, edits and saves the same. The folder keeps its name; the stamp makes browsers fetch it again (`ui/rich-text-editor-turkish.md`).

## Which answers are the owner's? (his word in the architect's window, or a poll once an agent channel is set up)
- Does the "Previous" editor (TinyMCE 3.5.10) leave? Proposed: yes, once RE2 has shown what only it does: with the upgrade a site set to it moves to the current editor, and "Editor version" leaves Site Settings › Appearance. It changes a running site: nothing of it is built before his word.
- What follows CKEditor 4: proposed by the architect from RE2's census, not before.

## What must it never do?
- Break an embedded map or video: 4.21.0 gives an iframe written with the IFrame dialog a `sandbox` (`config.iframe_attributes`). RE1 sets what today's embeds need and names it in its PR.
- Lose a change the house made in the folder (the Turkish texts, the skin, a plugin's file): RE1 lists them first.
- Add a plugin, take one away or change a toolbar; touch TinyMCE.

## Which steps? (each waits for the one before it)
- RE1 (M) 4.22.1: the house's changes listed (the shipped folder against an unchanged 4.20.0 build of `build-config.js`), a 4.22.1 build of the same plugins with them carried over, `versionCheck` off, `iframe_attributes` set, the files the new build no longer has on the Clean Up list. Opened on a sandbox as the next heading says. A build that cannot be had in the session is said in the PR, never replaced by hand-edited files.

- RE2 (M) after RE1, a census, nothing built: every place a rich text editor is drawn (panel, a site page in Edit mode, a visitor's form), who writes there and which markup the field must keep; what only TinyMCE does; which fields need HTML edited in place and which could take a few marks only, as the Workspace writing box does; the editors that edit HTML in place under a licence an MIT package can ship, each with its last release. Written to `ui/` with the steps it proposes.

- RE3 (S) close-out after RE2: the facts to `ui/rich-text-editor-library.md`; the steps the census and the owner's answers open are written here by the architect, else this file is deleted.

## What does RE1 open on its sandbox?
- A page region in Edit mode (inline), a product's Full Description, Source view, the Link, Image, Table and IFrame dialogs, a paste from Word, the Turkish texts; the browser's network list shows no request to another host.

## What is not covered?
- CodeMirror 5: gone from the package (`ui/rich-text-editor-library.md`).
- Splitting large source files: another matter, not planned.

Related: docs/memory/ui/rich-text-editor-library.md, docs/memory/ui/ai-write-tinymce.md, docs/memory/ui/settings-appearance.md
