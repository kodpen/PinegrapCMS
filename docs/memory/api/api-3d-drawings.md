---
name: api-3d-drawings
description: 3D drawings over the external API: the guide, a draft with its state, places and picture, and a draft laid under the words of a picture made with POST /files/drawings
---

## Which routes draw in 3D?
- `GET /files/drawings/3d-guide` (`files:read`): what a recipe is made of.
- `POST /files/drawings/3d-drafts` (`files:write`): draws a draft from `scene`, or from an earlier draft (`from`) with `change`.
- `GET /files/drawings/3d-drafts/{id}`: how far it is, and the places of its things. `…/{id}/picture`: its look.
- `POST /files/drawings` takes `drawing` where it takes `file`: the words over it stay text layers, which the site translates (`api-file-drawings.md`).

## What when 3D is not offered?
- Every one of them answers 403 `drawing_off` (`pg_drawing_3d_offered()`, `platform/drawing-3d-client.md`).

Related: docs/memory/api/api-file-drawings.md, docs/memory/platform/drawing-3d-client.md
