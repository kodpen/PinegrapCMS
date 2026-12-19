---
name: agent-canvas-keys-hunt
description: Hunt of an agent's canvas animation steps (2026-12-19): stored values read as Number() and String(), floats written as JavaScript does, detached sound placed as the editor places it
---

## What was read?
- `includes/workspace/canvas_keys.php` against `pg_image_editor_model.js` (KEYS, RECORD, FOLLOW, ATTACH, SOUND, CLIP, `groupFx()` / `groupFxSet()`), `setKey()` / `editKeys()` in `pg_image_editor_keyframes.js`, `clipDetach()` in `pg_image_editor_clip.js`, `attachFit()` in `pg_image_editor.js`.

## What was fixed?
- `ws_canvas_key_number()` (the twin of `Number()`) gave the fallback where the editor reads a number: blank text (0), `0x`, `0b`, `0o` text, a no-break space or other JavaScript space round the number, a list of one element (`[5]` is 5, `[]` is 0). A stored key such as `{ "scale": " " }` read 1 on the server and 0.05 in the editor. Every number of keys, clips and sounds goes through it.
- A sound's `id` and `name` were PHP casts: `true` gave `"1"` (the editor writes `"true"`), a name of `0` gave `"0"` (the editor `""`), and an array name threw "Array to string conversion", so the canvas read failed on such a document. `ws_canvas_key_string()` is `String()`, `ws_canvas_key_text()` is `String(v || '')`.
- `detach_sound` in a document whose `scene` names none of its scenes put the sound after every scene; the editor's `sceneStartAt()` at index -1 counts 0. `ws_canvas_sound_offset()` gives 0 then.
- Tests: `tests/workspace_agent_canvas_keys_test.php`, with the odd values run through the model in Node.

## What did the follow-up fix (#16749–#16754)?
- `ws_canvas_key_string()` of a float is ECMAScript Number::toString (`ws_canvas_key_float_string()`): fewest digits, exponent from 1e21 and below 1e-6, no `.0`, -0 as `0`; built on `sprintf()`, not `json_encode()`, so PHP 7.1 and 8 agree. It wrote `1.0e+21`.
- The Number() trim set is JavaScript's WhiteSpace and LineTerminator spelled out; `\s` under `/u` also took U+0085 and U+180E.
- A sound's `src` is `String(src || '')`: a one-element list was dropped, and `detach_sound` deleted that sound. `fileId` is `Number(x) || 0`, no `(int)`.
- Scene durations, transition `ms` and `motion` times read as `Number()`, text such as `"2000"` too; only JSON numbers counted, so Detach sound started late (`agent-canvas-scenes.md`). A non-finite carry is refused (`finite`): `agent-canvas-attach.md`.

## What read clean?
- Key set, move and remove (10 ms grid, the 5 ms match, the key at rest at 0, a stable sort for duplicate times, easing names and curves), group keys on every member with the opacity kept, the anim dropped only when no in, loop or out is left.
- Attach to: the circle and own-group refusals, the carry at rest with the text size refit, a scene switch carrying nothing.
- Follow: span and clip checks, source-to-board move with turn and mirror, thinning within a pixel, keys of the span replaced.
- Detach sound: speed, done, full and origin checks.

## What was left?
- `key_move` and `key_remove` refuse `key_none` where the editor does nothing: a refusal the agent sees, by design.
- No cap on a layer's key count; the edit's operation limit bounds one request, as the editor has none.
- An `in`, `loop` or `out` of `{}` counts as none when the last key goes (JavaScript keeps the anim); it holds no motion either way.
