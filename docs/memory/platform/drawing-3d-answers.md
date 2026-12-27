---
name: drawing-3d-answers
description: What a 3D drawing's answer from the /3d address holds: states, files, the places of things and of words in percent, the catalogue, the few recipe fields the software writes itself
---

## Which states has a drawing?
- 202 while it runs: `waiting` (`ahead`: how many before it), `drawing` (a long one with `step` [n, of]).
- 200 once it has ended: `done` (`result`, `seconds`), `refused` (`reason` names the place and the fault), `failed` (`code` `too_long`, `trouble` or `away`), `stopped`.

## What does `result` hold?
- `files` [{name, what, type, bytes, sha256}]. `what` is `look` (JPEG, at most 1024 px and 92 KB, for an assistant's eyes), `picture` (WebP), `original` (PNG, a final's alone), `turn` (one WebP with all views in rows), `model` (GLB), `loop` (an MP4; with `clear` a WebP and a WebM), `still` (a loop's first picture).
- `width`, `height`, and places in percent of the picture from its left top corner. `items` {id: {`box` [left, top, right, bottom], `seen` (how much of it is not hidden), `write` [{`middle` [x, y], `width`, `height`, `angle` (degrees, clockwise), `ground`, `ink`}]}}: `write` is where words fit on the thing, the colour there and a colour that reads well on it.
- `free` {left, right, top, bottom}: how much is empty at each side. `beside` {side, ground, ink}: the widest empty side, the title's place.
- `notes`: what to look at, in English. `scene`: the whole recipe as drawn; it is what the site keeps and what the next `change` starts from.
- `turn` {picture, frames, columns, rows, side}; `loop` {pictures, seconds, width, height, clear}.

## What does the catalogue hold?
- `version`; `guide`, English text for an assistant in four parts: `start` (6,500 characters), `things` (the list, 4,300), `shapes` (4,400), `movement` (1,900).
- `groups` {key: words}; `things` {name: {en, tr, group, size [w, d, h], places {place: {color, share}}, bars, floats, words, picture}}. `places` are the parts that take a colour, `bars` marks a face with bars that stand for words, `words` are further search words; a picture's address is made from the thing's name (contract), not read from `picture`.
- `limits`, `kinds` (the fields each kind takes); `examples` {how, rules, list [{name, picture, request {en, tr}, shows, words, size, free, places, write, scene}]}: eight finished drawings, each with the request it answers.

## Which recipe fields does the software write itself?
- Scene: `size` [w, h], 240 to 2400 px; `stage` "#rrggbb", or {"transparent": true} for a cut-out with a soft shadow; `light` day, warm, cool, evening or night; `camera` {"height"}, degrees above the horizon (4.5 without it, 78 is a view from above).
- Item: `id`, `object` (a name of `things`), `at` [x, y], `turn` [x, y, z] in degrees (x tips the top towards the viewer, y leans it to the right, z turns the front) or z alone, `colors` {place: "#rrggbb"}, `blank` true for a face that words will be laid on.
- A change: {"light": "warm", "items": {"box": {"turn": 20}, "star": null}}: only what changes; null takes a thing away.
- Everything else in a recipe is an assistant's: kept and sent back as it came. It is decoded as objects (`json_decode($text)` without `true`), since an empty `{}` that became `[]` is refused.

## What is in `tests/fixtures/drawing_3d/answers.json`?
- One answer of each state and kind, the refusals in the API's form, a catalogue of 24 things and one example; with `sent`, a body whose id stands in `call`. The client's tests and its stand-in read it (`drawing-3d-client.md`).

Related: docs/memory/platform/drawing-3d-contract.md, docs/memory/platform/drawing-3d-rules.md
