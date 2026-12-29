---
name: assistant-points-at-a-record
description: An assistant fills a field that points at another record, product or page (an artwork's artist, an episode's podcast) by name or code; the card says the name
---

## Can an assistant fill a field that points at another record?
- Yes, one that holds one of them (`ws_answer_points()`): on a new record (`record_new`), a stored one and a new submission (`form`), and a post of the flow box "Write a post" (`draft_post`). Until then a new record had no such field, so an artwork, an episode or a performance made from the ready templates could never be published: its artist, podcast or play is required.
- The answer is the record's name or its reference code. `ws_answers_pointed()` turns the name into the code in `ws_changes_input()`, so the form keeps what its screen keeps.
- A name two records share, or none, is refused with what the field offers, each with its code (the first forty).
- What is offered goes by the person (`ws_answer_choices()`): the complete records of a collection whose form they may edit, else only those every visitor is offered; products on sale; pages every visitor may open. The refusal names no other record, not even one asked for by its code.
- A required one left out of a new record is refused with the choices; with nothing to choose yet the record is saved without it. A change that leaves it out is written as it is.
- The window of "New post" draws no control for such a field; it is filled on the item's screen, as before.

## What does the approval card show?
- The name (`ws_answers_pointed_names()` in `ws_change_show()`), not the ten-character code. Who reads the card is not known there, so only a record every visitor may open is named; another keeps its code.

## Which fields does an assistant still not fill?
- A single check box, which is a statement of the person, and a field that points at several records.
