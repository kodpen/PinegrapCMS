---
name: discussion-edit-drawing
description: The drawing of the people picker and a discussion's two drawers (discussion-edit-drawing/edit.html): its four boards, what the architect decided in it, how it is rendered
---

## Where is it?
- `plans/discussion-edit-drawing/edit.html`, on the look sheet's tokens (`ui/look-sheet/sheet.css`); `?theme=light` draws the light sheet. Renders: `edit-dark.jpg`, `edit-light.jpg`.
- The screens' words are Turkish, as the owner reads them; the numbered changes are English and give each new label's English text.

## What are its boards?
- A, today: "People in the discussion" with the picker squeezed to a strip, the agents' settings at its foot, and the menu whose only named way there is "Bring people in".
- B, the people picker (step DED1): eight people or fewer, more than eight as it opens, two chosen, searching and keys, nobody matches, refused; the row three times enlarged with its measures; ten changes.
- C (DED2): "People in the discussion" as a drawer that only shows, and the discussion's menu; five changes.
- D (DED2): the new drawer "Edit discussion" and the same on a phone; seven changes.

## What did the architect decide in it?
- Two drawers, as a channel has Channel info and Channel settings: one shows, one changes. The owner's trouble was settings found under a list of people.
- Each part of "Edit discussion" saves by itself, because the agents' part already does: one Save for the name and the people beside parts that save at once would mislead.
- "Rename" leaves the menu: the name is the first field of "Edit discussion". "Bring people in" stays, as the commonest change.
- The picker: a search only above eight people; a chosen row never moves, the chips show the chosen without scrolling; the second text of a row is the person's department.
- The picker is `flex: none`: a box that scrolls inside itself is shrunk to nothing by a drawer's column, which is the strip of board A.

## How is it rebuilt?
- A headless browser at 1,720 px wide, the full page, once more with `?theme=light`; cut under the last board and saved as JPEG.

## Was the owner asked?
- Yes, with the dark render as an agent question (agent channel message 2403). Owner (2026-12-15): "Bu hâliyle işe ver".
