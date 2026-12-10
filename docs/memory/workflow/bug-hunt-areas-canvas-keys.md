---
name: bug-hunt-areas-canvas-keys
description: The bug hunt of an agent's canvas keys, Attach to, Follow and Detach sound (includes/workspace/canvas_keys.php, #14799): what it fixed and what it read clean
---

## What was the area?
- `includes/workspace/canvas_keys.php`, the PHP twin of the image editor's key, group, Attach, Follow and Detach sound steps in `assets/js/pg_image_editor_model.js`, with the motion route and Pinegrap AI's tool text.

## What did it fix?
- Opening another scene moved a follower of Attach to: the carry at rest (`ws_canvas_attach_keep()`, `M.attachKeep()`) compared the scene left with the scene opened by layer id, and a copied scene shares its ids. Both sides now carry nothing over a scene switch (`workspace/agent-canvas-attach.md`).

## What was read clean?
- Compared with the editor's model in Node on random documents: `key`, `key_move`, `key_remove` on layers and groups (1,800 cases), attach, detach and the carry with text letters and group targets (1,500), the attach refusals, and `follow` on turned and mirrored clips with keys of their own (600). The only differences: a `t` or `new_t` past `motion.duration`, which the server refuses on purpose, and last-digit float noise of `pow()`.
- Detach sound: the refusal order, the duplicate check, the id and the scene offset match `clipDetachWhy()`, `clipDetached()`, `soundId()` and `sceneStartAt()`. `dry_run` stops before the keep. No PHP above 7.1.
- Not faults, as the editor does the same: a redaction may be attached and a group holding one may take keys (the draw keeps a redaction still); keys on an erased or adjusted area are not refused.
