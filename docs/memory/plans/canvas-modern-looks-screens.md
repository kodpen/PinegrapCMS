---
name: canvas-modern-looks-screens
description: Plan canvas-modern-looks, the surface's controls in words (ML1-ML7): the Fill part and its gradient bar, ready gradients, blobs, the Blend row, Texture, Shadow, Duotone; the words and their Turkish
---

## How is the Fill part put together? (ML1, ML2; drawn: `ui/image-editor-fill-drawing.md`)
- A part with the head "Shape fill" (on a ground "Background", on a text "Background color"), the chosen kind on the head's right.
- Four tiles that draw themselves, 68 px high so a long name takes two lines: No fill, Color, Tint, Gradient (a ground: Transparent, Color, Gradient, Blobs; a text's background: none, Color, Gradient). No fill, Color and Tint take the layer's colour as today. ML17 adds Glass.
- Gradient chosen, under the tiles in this order:
  - the gradient bar: 28 px high, radius 8, painted with the stops from left to right whatever the angle; each stop a 16 px knob in its colour with a white ring, the chosen one with the accent halo. A press on the bar adds a stop in the colour found there (five at most); a drag moves one; dragged more than 24 px off the bar it goes (two always stay). Each knob is a slider for the keys: arrows 1 %, with Shift 10 %, Delete removes.
  - one row: Linear and Radial as an icon row, the Angle number field (hidden for Radial), Reverse.
  - "Stop color": the core's colour control for the chosen stop.
  - "Ready gradients": two rows of six swatches (28 px high, radius 8), the first row made from Site colours.
- Blobs chosen: a row of three to five colour dots with an add dot and a remove dot (gone at five and at three), the colour control for the chosen dot, a Softness slider row and Shuffle (a new seed).
- One drag of a knob or a slider is one undo step.

## Where do the other surface controls sit?
- Blend (ML3): Select's panel, a row under Opacity: the label and the editor's select with Normal, Multiply, Screen, Overlay, Soft light. With several layers chosen it shows their one value or a dash.
- Texture (ML5): a part in Select's panel for any layer and in the Frame panel under Background: tiles None, Grain, Paper, Dots drawing their own texture; then Strength and Size slider rows.
- Shadow (ML6): a part of tiles None, Soft, Hard, Glow; under Details the colour control, Blurriness and Distance slider rows and the Angle field.
- Duotone (ML7): Adjust's Filters tab, a second group of tiles under the nine filters, each showing the picture in its two colours; Custom opens two colour controls, "Dark color" and "Light color".

## Which words, and their Turkish?
- A key the product already translates is used as it is when its Turkish fits here: Gradient (Gradyan), Linear, Radial, Angle, Color, Shadow, Soft, Hard, Glow, Normal, Multiply, Screen, Soft light, Paper, Strength (Yoğunluk), Size, Distance, Background, Details.
- New keys, added with `php tools/tr_add.php` (the tool refuses a key that exists; then its Turkish is read and, if it reads wrong here, the architect is asked for another key):
  - "Stop color" / Durak rengi; "Ready gradients" / Hazır gradyanlar; "Reverse gradient" / Gradyanı ters çevir; "Color blobs" / Renk lekeleri; "Softness" / Yumuşaklık; "Shuffle" / Karıştır; "Add a color" / Renk ekle; "Remove the selected color" / Seçili rengi çıkar.
  - "Blend mode" / Karışım kipi; "Overlay blend" / Kaplama (the product's "Overlay" is another thing).
  - "Texture" / Doku; "No texture" / Doku yok; "Grain" / Kum; "Dots" / Noktalar.
  - "Blurriness" / Bulanıklık (the product's "Blur" is a verb); "No shadow" / Gölge yok.
  - "Duotone" / Çift ton; "Dark color" / Koyu renk; "Light color" / Açık renk; "Custom duotone" / Özel çift ton.
- The other packages' controls and words: `plans/canvas-modern-looks-screens-2.md`.

Related: docs/memory/plans/canvas-modern-looks.md, docs/memory/plans/canvas-modern-looks-steps.md, docs/memory/plans/canvas-modern-looks-screens-2.md
