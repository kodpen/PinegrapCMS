---
name: tour-card-foot
description: The foot of the interface tour's card (pg_tour.css): the dots on one row, Skip, Back and Next step on the next, so long words in any panel language stay inside the card (#17673)
---

## How does the foot hold long words?
- Two rows in `.pg-tour-foot`: the dots, then Skip at the start, Back and the forward button at the end; buttons that still do not fit wrap inside the card. The widest set is the German last card ("Überspringen", "Zurück", "Fertigstellen"): it fits one row of the 330px card with the .7rem button padding, so do not widen it.
- Before #17673 the dots stood beside the buttons: in Spanish the forward button ended 17 to 93px past the text, most in the Workspace tour with its 14 dots.
- A card with a drawing is 360px wide, but edge to edge under 576px like any other.

## What checks it?
- `tests/tour_engine_test.php`: `…_foot_has_room_for_long_button_words`, `…_phone_card_with_a_drawing_and_parked_ring`.

Related: docs/memory/ui/guided-tour.md, docs/memory/ui/tour-ring-and-sheet.md
