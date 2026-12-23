---
name: canvas-drawing-quality-recipe
description: How the trial scenes get their soft, three-dimensional look in plain SVG, in numbers: ground, light, volume, shadows, depth, words, no filter; what CQ9 writes into the drawing guide
---

## What is this?
- The scenes `canvas-drawing-quality/scene.svg` and `scene-plain.svg` read back as rules. The numbers are for a board of 1200 x 675; another board multiplies them by its shorter side / 675. CQ9 turns them into the guide's part "Illustration" in fewer words.

## What makes the ground?
- A slanted gradient of three light tones of the palette, two or three large soft circles in the corners (a radial gradient of one colour that fades to nothing, radius 280 to 360), and a lighter band from 70 % of the height down as the floor. Never white, never one flat colour.

## Where does the light come from?
- From the top left, for every object of the drawing. Each part below follows it.

## How does a flat shape become round?
- Its fill runs across: shade at the left edge, the lightest tone at 22 %, the base at 62 %, the darkest at the right edge. A ball has a radial gradient with its centre at 35 %, 30 %.
- A "clay" filter over it: an inner shade at the lower right (the shape's alpha blurred by 12, moved by -12, -14, taken out of the shape, in a dark tone of its own colour at 45 %) and an inner light at the upper left (blur 7, moved by 9, 10, white at 80 %). For a small part a third to a fifth of these numbers.
- No outline around a shape. Arms, legs and handles are strokes 34 wide with round ends under the same filter.

## How does it stand on the ground?
- Two ellipses under each standing thing: a wide soft one (blur 13, 40 to 50 %) and a small dark one where it touches (blur 2.6, 55 %).
- What floats casts its own shape, 6 to 26 lower, blurred by 13 to 30, at 28 to 42 %.
- A shadow is a dark tone of the palette, never black.

## How does it get depth?
- Three planes: one or two blurred shapes far behind (blur 6), the subject, something small in front at the edge.
- Things overlap: a hand over a label, a label over a window. A window or card is turned by 3 to 6 degrees.
- A fine grain over all (`feTurbulence`, soft light, 10 %) takes the banding out of the gradients.

## What if the server has to draw it alone?
- Then no filter, mask or blend: `pg_image_draw_svg_plain()` refuses them and the picture waits for an open panel page. The look stays near without them (`scene-plain.svg`).
- A soft shadow is an ellipse with a radial gradient of four stops (62, 34, 10, 0 %); a far ball fades out at its rim; an edge is the same shape 6 lower in a darker tone; a limb is a 34 wide stroke in the shade with a 20 wide light one on it, 4 up and left; a body's gradient has six stops.

## Which colours?
- One main colour in four tones, a warm one for the thing the drawing is about, one signal colour in small parts. Darkest text on the lightest ground.

## How does a figure stay a friend?
- One simple body, a face in its upper half: eyes far apart, dark, each with two white points, small cheeks, an open smile. Two arms, one of them doing what the drawing tells.

## How are the words written?
- As few as the thought needs; at 1200 wide nothing under 17.
- Each is a `text` of its own at the top level of the SVG, turned with `rotate` at most, on a face seen from the front, in one colour or one gradient over the whole of it; a word in another colour is a `text` of its own with its own x.
- Weights 300, 400, 600, 700, 900 (500 and 800 after CQ10); a family of the site; no letter spacing before CQ10.
- Its place has room for a third more letters: another language is often longer.

## How large may it be?
- The scene takes 15 KB. A drawing over 60 KB is drawn too finely for its size: `draw_illustration` takes no more, and a canvas's document ends at 1 MB.

Related: docs/memory/plans/canvas-drawing-quality.md, docs/memory/workspace/agent-canvas-guide.md
