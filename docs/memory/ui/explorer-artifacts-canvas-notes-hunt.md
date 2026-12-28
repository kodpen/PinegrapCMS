---
name: explorer-artifacts-canvas-notes-hunt
description: Bug hunt of 2026-12-28: the File Manager's Artifacts view, the artifact mark over the API, and the notes pinned on a canvas for the assistant: fixed, read clean, left
module: explorer_artifacts
---

## What did the hunt of the Artifacts view and the canvas notes fix? (#22595)
- A line with notes written while the assistant works told it where the notes stand and not what they say ([[assistant-talk-canvas-notes]]).
- A file rotated, optimized or written over outside the canvas stayed an artifact in the view, the badge, the count and the API, and opened flat ([[explorer-artifacts-list]]).
- Paste, Duplicate and a folder's copy of an artifact made a flat file ([[image-editor-artifact-mark]]).
- A PDF made in the canvas was counted under Animations and opened its file window, which had no way to the canvas.
- On a phone with the scenes unfolded the notes' bar was cut above its labels ([[image-editor-assistant-notes]]).

## What was read clean?
- Rights: a person with one folder sees, counts and copies its artifacts alone; the API answers 404 for a private folder's file and an attachment and leaves both out of lists and counts; without `files:read` it answers 403.
- The view with none, one kind and 3,000 (list 0.13 s, page 0.5 s); chips, search and selection together: an action takes only the files shown; bin and restore, move, save over, restore a version, `?file=N&canvas=1`.
- Notes: in no document, version or saved picture, nor on another file; kept over Save, restore, reload, undo and redo; moved, locked and deleted layers, a second scene, eleven notes, Turkish, Arabic, emoji; keyboard alone; 390 px by touch, dark, German.

## What was left?
- An Arabic note's closing mark stands on the wrong side in its chip, as in every line of the talk: nothing there sets a direction.
- Not tried: a real model's answer, a mail with an artifact, an S3 store, 3D drawings.

Related: docs/memory/ui/explorer-artifacts-list.md, docs/memory/ui/image-editor-assistant-notes.md
