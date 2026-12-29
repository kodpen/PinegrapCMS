---
name: widget-list-starters-by-name
description: What a palette list of "Lists in a record" lands as (_sdListStarter()): each source its own starter, a part's inner list found by its source's name, the test that goes through all of them
---

## How is the starter of a palette list chosen?
- `_sdListStarter()` in `style_designer.src.js` picks it by the source. A list that a widget's part already draws is taken out of that part's tree by the source's name, never by its place among the children: a part gains lines, and a place then names another element.
- Symptom before (#23204): "Orders that spent the card" landed as "Orders of the member", so a customer read every order of theirs under each card; "Gift cards of the item" landed as an "Event" block with no list in it.
