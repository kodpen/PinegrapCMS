---
name: assistant-draw-picture-card
description: The card of a picture the Assistant's draw_picture made (board B4): a card for each picture, Place it, Edit in Artifact Canvas, Draw again
module: designer_ai_picture
---

## How is its card drawn? (board B4)
- A card for each picture of the proposal (`drawPictureCards()`, #16951); Place on any applies the whole proposal, Edit opens that card's picture. The proposal's other lines ("and {n} more changes", details, words, the check) are on the first card alone; a separate look for two pictures is not designed.
- `drawPictureCard()`: head "Picture for {page}", the picture at its own shape (at most 160 px high; "Drawing the picture…" while pending), the lines "1200 × 600 · studio-team.jpg, 2 text layers", "Saved in “{folder}” as a canvas picture", and "and {n} more changes of the page" when it changes more than its pictures.
- Then the check's line and "Place it" (Apply), "Edit in Artifact Canvas" (`openImageEditor` over the same file: the address stays), "Draw again" (writes "Draw the picture again in another way." into the box; nothing runs before Send).
- The button reads "Place it": the key "Place" is the noun "Yer" in Turkish.
- Start row "Make a picture"; work list "Drew a picture", "1200 × 600".

Related: assistant-draw-picture.md, assistant-draw-picture-hunt.md
