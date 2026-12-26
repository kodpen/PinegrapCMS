---
name: drawing-3d-trial
description: tools/drawing_3d_trial.php, which asks Pinegrap AI for twelve 3D drawings on a real site and writes a page of pictures and a table: its limits, what it leaves, how it is tried against stand-ins
---

# The trial of the 3D drawings (tools/drawing_3d_trial.php)

## What does it do?
- It asks Pinegrap AI for the twelve drawings of the plan's trial, one run each, by the site's own road: a talk line with an empty canvas's outline, `ws_talk_ask()`, `ws_ai_kick()`, the tools of `includes/workspace/canvas_ai_drawing3d.php`. No tool is copied.
- The full size of the placed drawing is ordered as the server orders it for a canvas (`pg_drawing_3d_order('final', …)`): with no browser open nothing else would.

## Why is it a tool and not a test?
- It spends the licence's drawings and tokens of the day. Tests and sandboxes use stand-ins alone.

Related: docs/memory/workspace/assistant-canvas-3d-drawings.md, docs/memory/platform/drawing-3d-client.md
