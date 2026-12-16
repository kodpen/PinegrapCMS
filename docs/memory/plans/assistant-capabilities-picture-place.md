---
name: assistant-capabilities-picture-place
description: Plan assistant-capabilities, step AC3: where a picture drawn in a talk is saved, and how a proposed record's picture becomes one visitors can open
---

## Where is a picture drawn in a talk saved?
- In the talk's own private folder, "Assistant <id>", the one place a talk keeps what it makes; the design of AC9 is kept there too. Only the person reads it. In the Studio the picture stays in the design's folder as built (`designer/assistant-draw-picture.md`).
- Every picture of a talk goes there, whatever it is for. Nothing a talk draws can be opened by a visitor until a person applies a change that uses it.

## How does a proposed record get its picture?
- Architect (2026-12-16), asked by a coordinator before AC3 was coded: the proposal's card names the picture in the talk's folder ("Picture: mug-navy.png"). A file there cannot be opened by a visitor, so tying it to a product as it is would show a broken picture on the site.
- Applying the change copies the file into a public folder and ties the copy to the record through the catalogue's own file field. The picture in the talk's folder stays, so "Edit in Artifact Canvas" and "Draw again" keep working on it and a later edit never changes the product's picture behind the person's back.
- The folder: the one the record's file field stores an upload into for that person; where the field has none of its own, a public folder directly under the top folder named after the record's kind ("Products"), found by that name outside the Recycle Bin, else made, as `pg_design_ai_attach_folder()` does for a design.
- The copy keeps the picture's name; a name taken there gets a number. Applying twice does not copy twice: the change remembers the copy it made.
- The copy is made with the rights of the person who applies: someone who may not add files to that folder gets the refusal's sentence and the record is not changed at all, never changed without its picture.
- Undoing the change, where the change can be undone, takes the tie away and moves the copy to the Recycle Bin when nothing else uses it.
- A picture that is already public, one drawn in the Studio's design folder, is tied as it is, with no copy.

## Why not save a record's picture into a public folder at once?
- A proposal is only proposed: a picture nobody has accepted would be reachable by its address, and a refused proposal would leave it there.
- Leaving a record's pictures out of AC3 would send the "New product" card out without the picture the person asked for.

Related: docs/memory/plans/assistant-capabilities-screen.md, docs/memory/plans/assistant-capabilities-download.md
