---
name: picture-files-load
description: How the 14 files of the image editor and the picture work are loaded since functions.php no longer names them: the loader, who calls it, which places need one file, what it saved
module: picture_load
---

## Who loads the picture files?
- Not `functions.php` (PR #21473). It loads `includes/fn/picture_load.php`, whose `pg_picture_load()` brings `image_editor.php` with its `_data`, `_design`, `_drop`, `_unkept` and `_words`, `picture_translation.php` and `picture_drawing.php`. `image_editor.php` brings the other six: `drawing_3d.php`, `_layer`, `_things`, `problem_report.php`, `problem_report_send.php`, `push_broker.php`.
- Whatever edits a picture, draws one, keeps a version of a file or reads a picture's words calls it before the first line that names one of their functions or constants. The second call costs nothing.
- A file that is not in the general load is required where it is used; nobody asks whether its function is there.
- Still in the general load: `image_engine.php`, `image.php`, `image_focus.php`, `shop_pictures.php`: a page draws its pictures and their sizes with them.

## When is one file required instead?
Where many requests pass and only a small question is asked. The whole family is 3.1 MB on PHP 7.1 (2.8 on 8.6):

| File | MB | Where |
|---|---|---|
| `picture_translation.php` | 0.4 | a translated page a visitor reads, the file lists, the picker, the translation screens and jobs |
| the same and `picture_drawing.php` | 0.5 | the foot of a panel page, which asks whether a picture's words wait to be drawn (`pg_picture_tr_auto_tag()`); the editor's files come only when one waits |
| `drawing_3d.php` | 0.4 | the connections' list, the agents' guide, a canvas design's parts |

- A page in the site's own language loads none of them. A function of `picture_translation.php` or `picture_drawing.php` that needs the editor calls `pg_picture_load()` itself.
- The general job loads them all in each tick, as it asks for old file versions to clear: a tick's own peak stays as it was.
- `tests/functions_manifest_load_test.php` says when such a place needs more than it requires; `tests/request_memory_limit_test.php` that the bare load and a panel page's foot stay without the editor.

## How does a test stand in for one of their functions?
- A test that runs a file in a process of its own declares `function pg_picture_load() {}` beside its stand-ins, or requires `picture_load.php` and lets the real files come. Both together end with "Cannot redeclare".

## What did it save?
Peak MB of the bare load at CI's path, Turkish, no OPcache (2026-12-26):

| Load | PHP 7.1 before | after | PHP 8.6 before | after | Ceiling |
|---|---|---|---|---|---|
| A visitor's page | 83.34 | 80.26 | 80.49 | 77.67 | 85 → 82 |
| A panel screen | 88.26 | 85.18 | 85.03 | 82.15 | 90 → 87 |
| The general job, nothing due | 89.02 | 85.94 | 85.71 | 82.84 | 91 → 88 |
| A Site API call | 145.74 | 142.61 | 137.61 | 134.71 | 147 → 145 |

Related: docs/memory/core/functions-manifest-load.md, docs/memory/core/office-files-load.md, docs/memory/platform/request-memory-limit.md
