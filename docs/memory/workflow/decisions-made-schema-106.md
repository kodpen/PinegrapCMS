---
name: decisions-made-schema-106
description: Decisions made, schema part 106 (2026-12-24, poll 481), owner: the File Manager gets an Artifacts view of what was made in the Artifact Canvas; file_versions.artifact marks it
---

## Where are the rules and the other parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before is schema part 105, on rooms and devices for bookings.
- Built by the plan `plans/file-manager-artifacts.md`.

## Does the File Manager show what was made in the Artifact Canvas in one place? (owner, 2026-12-24)
- Owner, to the architect: "dosya yöneticide Dosyalar, görseller sayfalar var ama artifact canvasla oluşturulmuş herhangi bir içerik yok. bunlar görsel, video, gif vs. ve sunum olabilir. bunların hepsinin girdiği Yapıtlar sekmesi olursa iyi olur bunlar orada kolay erişilebilir olur ki onlar diğer görsellerden ayrı olarak düzenlemeye daha uygun yapıtlar".
- Decided: a view "Artifacts" ("Yapıtlar") beside Files, Pictures and Pages, holding pictures, animations, videos and presentations made in the canvas, each opening in the canvas.

## Does a photo that was only cropped or adjusted count? (owner, 2026-12-24, agent channel poll 481, message 7565)
- Read in code first: every canvas save keeps the file's document in `file_versions.doc_json`, a cropped photo's too, so "keeps a document" alone would fill the view with product photos.
- Owner (2026-12-24, poll 481): "Hayır, yalnız tuvalde yapılanlar". Not chosen: "Evet, katmanlarıyla açılan her dosya" (no schema).

## Which schema? (architect's shape, 2026-12-24)
- `file_versions` gets `artifact` TINYINT UNSIGNED NOT NULL DEFAULT 0 and the index `idx_artifact` (`artifact`, `file_id`). The table is the open version's own (11.0.140), so the column is written in its creating step with a catch-up step for databases that ran the earlier shape (`release/open-version-creates-last-shape.md`), and existing rows are marked once from their documents.
- No column on `files`: the mark is the newest version's, so a file changed outside the canvas (its newest row then holds no document) leaves the view by itself.

## What is an artifact? (architect, 2026-12-24)
- A save whose document is a canvas of its own (a blank canvas, a design an assistant or an agent drew, a design file opened as layers), a presentation, an animation or a video, or a photo that holds at least one layer (text, shape, picture, marking).
- Never: a photo whose document holds only crop, turns, adjustments, a filter or a frame; a redacted save (`ui/image-editor-redact.md`); a row without a document.
- One pure function decides it from the document, and the one writer of version rows sets the mark; no screen and no query reads the document to decide.
- A file is listed while its newest version carries the mark.

Related: docs/memory/ui/image-editor-versions.md, docs/memory/ui/image-editor-overview.md, docs/memory/release/open-version-creates-last-shape.md
