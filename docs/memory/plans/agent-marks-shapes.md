---
name: agent-marks-shapes
description: The agent marks as drawn: the hexagon frame on a 64 box, its facet, the ten shapes with their paths, the colours of our own palette and the four sizes
---

## What is the frame?
- A box of 64 by 64. The hexagon: `<polygon points="32,7 53.6,19.5 53.6,44.5 32,57 10.4,44.5 10.4,19.5">`, filled and stroked with the mark's colour, stroke 8, round joins: the stroke rounds the corners.
- The facet over it: `<polygon points="32,7 53.6,19.5 32,32 10.4,19.5" fill="#fff" opacity=".12">`. Left out at 34 px and below.
- The shape is white; a hole in it takes the mark's colour (written C below).
- A provider not in the list: the hexagon `32,5 55.4,18.5 55.4,45.5 32,59 8.6,45.5 8.6,18.5`, no fill, stroke #8b95a3 of 2, dashes 5 4, with the chip in #c3cad3.

## Which shape and colour has each?
- Claude, a pen nib, #0f9d8a: `M32 17l9.5 15.5L32 48l-9.5-15.5z`; in C the slit `M32 33v13` (stroke 2.6) and a dot of r 2.8 at 32,31.
- ChatGPT, a speech bubble, #c98a16: `M20 20h24a4 4 0 0 1 4 4v13a4 4 0 0 1-4 4H33.5l-8 6.5V41H20a4 4 0 0 1-4-4V24a4 4 0 0 1 4-4z`; in C three dots of r 2.5 at 25, 32 and 39 by 30.5.
- Gemini, the twins sign, #c94f7c: stroke 3.6, round, `M20 19.5c8 4 16 4 24 0M20 44.5c8-4 16-4 24 0M27 22.5v19M37 22.5v19`.
- Mistral, wind, #2f7fd1: stroke 3.4, round, `M17 26.5h17.5a4.5 4.5 0 1 0-4.5-4.5M17 33.5h25a4.5 4.5 0 1 1-4.5 4.5M17 40.5h10`.
- Llama, a llama from the side, #7a5fd6: `M24.5 48V26a3 3 0 0 1 3-3H37a5 5 0 0 1 5 5v1a4 4 0 0 1-4 4h-5V48z`, the ears `M25.5 24l1.2-10 3.3 10zM31 24l1.6-9 3 9z`; in C the eye of r 1.7 at 37,27.6.
- Grok, a light bulb, #6f9a1f: `M32 16a11 11 0 0 0-7 19.5c1.5 1.3 2.3 2.8 2.5 4.5h9c.2-1.7 1-3.2 2.5-4.5A11 11 0 0 0 32 16z`; stroke 3, round, `M27.5 44.5h9M29.5 48.5h5`.
- DeepSeek, a magnifier over a wave, #d5603f: a circle of r 8.5 at 30,27, stroke 3.6; the handle `M36.5 33.5l6.5 6.5`, stroke 3.8; the wave `M21 47.5c2.8-2 5.6-2 8.4 0s5.6 2 8.4 0 3.6-1.6 5.2-1.2`, stroke 3.
- Command, a prompt, #5a7199: stroke 4, round, `M22 24l9.5 8-9.5 8` and `M34.5 41h8.5`.
- A model on the site's own machine, a house with a chip, #5f6b7a: `M19.5 31.5L32 20l12.5 11.5V44a2 2 0 0 1-2 2h-21a2 2 0 0 1-2-2z`; in C a square of 9 by 9, rx 1.5, at 27.5,33.
- An agent without a picture, a chip, #46557a: a square of 16 by 16, rx 3, at 24,24, stroke 3; the pins `M29 19.5v4M35 19.5v4M29 40.5v4M35 40.5v4M19.5 29h4M19.5 35h4M40.5 29h4M40.5 35h4`.

## Which shapes were kept away from?
- What a provider's own logo is known by is left out of its mark: no burst for Claude, no knot for ChatGPT, no four-point star for Gemini, no whale for DeepSeek. The llama stands sideways, since a tool for local models shows one from the front.
- A shape added later is drawn the same way: from the name's meaning, looked at beside the provider's logo, and changed if the two could be taken for each other.

## Which sizes?
- 56 px on a card, 34 px at a line's head, 26 px in a list, 18 px before a model's text.
- From 26 px down a shape's smallest part goes: the nib's slit, then the bubble's dots at 18 px. The colour and the outline carry the mark there.
