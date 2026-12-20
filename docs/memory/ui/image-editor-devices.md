---
name: image-editor-devices
description: Artifact Canvas device frames (ML14): the Devices chip, a photo frame whose shape names a device, M.devicePath(), tone and address, both renderers, opened SVG and the server's draw
module: image_editor
---

## What does a person see?
- Elements' chip "Devices", between "Picture frames" and "Layouts": five tiles drawing Phone, Tablet, Laptop, Desktop screen, Browser window. A press puts an empty device mid-stage, 45 % of the visible board, named and picked; one undo step.
- It fills as any photo frame (`image-editor-frames.md`): a drop, Choose a picture, Move the photo, Zoom. The photo covers the screen, not the whole box.
- After the frame's part, "Tone": tiles Dark, Light, Color; Color adds the core's colour control. A browser window adds "Address text", one line. A tone or a colour dot is one undo step, typing one step.

## What does a device keep?
- An ordinary frame layer (`type: 'frame'`) whose `shape` is `phone`, `tablet`, `laptop`, `desktop` or `browser` (`M.deviceKind()`). Plus `tone`: `dark`, `light` or `#rrggbb`; a browser's `address`, at most 120 letters.
- `d`, `vw`, `vh` hold the screen at the device's own size, so a drawer that knows no devices still cuts the photo to about the screen.
- `M.deviceNorm()` makes them sound: an unknown tone is dark, the address one trimmed line, gone when empty or on another device. A new phone, tablet, laptop or desktop starts dark, a browser light.

## How is it drawn?
- `M.devicePath(kind, box)`: `screen` (`{ x, y, w, h, r }`), `clip` (its path), `parts` (`[{ role, d }]`: `body` even-odd with the screen as its hole, `detail`, `field`, `dot0`-`dot2`), `field` (the browser's address line). Lengths are shares of the box's shorter side, so a stretched device keeps its bezels.
- `M.frameWindow(l)` gives the box the photo covers: a device's screen, else the frame's box; `frameFit()`, `frameScaled()` and `frameMove()` use it.
- `M.deviceTone()`: dark and light are fixed; a colour is the body, its details darker, its field lighter. The browser's dots are the same in every tone. `M.deviceAddressFit()` cuts the text with an ellipsis to its field, the same on both renderers.
- Stage (`deviceNode()`) and canvas (`devicePaint()`) draw the same order: photo cut to the screen (or the empty screen and "Your picture"), the parts, the address.

## How do an opened SVG and the server treat it?
- An opened SVG file saves the stage's markup: path, clipPath, image and text with `fill-rule`, all kept by `pg_svg_sanitize()`; nothing new to its list.
- The server's drawing (`platform/image-server-draw.md`) knows no frame type, so a canvas with a device waits for a browser (tested).

## Where is the code?
- `assets/js/pg_image_editor_frames.js`, sections "device frames" (drawing) and "the Devices chip and a device's panel" (`addDevice()`, `deviceSet()`, `devicePanel()`, the tiles). Model: the DEVICES section before the canvas crop, exported with FRAMES.
- Labels: `pg_image_editor_strings_devices()`, merged by the frames' function.
- Tests: `tests/image_editor_device_test.php` (each kind's screen inside its box, tones, the norm, the photo on the screen, the address cut, the server, the chip, panel steps and both drawings on an editor).

Related: docs/memory/ui/image-editor-frames.md, docs/memory/ui/image-editor-layouts.md, docs/memory/ui/image-editor-elements.md
