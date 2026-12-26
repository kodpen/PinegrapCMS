---
name: assistant-message-while-working
description: Plan (owner 2026-12-26): a line a person writes while an assistant is working gets a short answer at once and is taken into the running work at its next step; steps AMW1-AMW4
priority: 7
---

## What is asked?
- Owner (2026-12-26, in the architect's window, of an agent that answered him in a line and went on working with his message taken in): "sohbeti sürdürdün ancak sürdürmene engelleyecek şeyi de sıraya aldın. pinegrap asistanı içinde aynısını yapmak isterim".
- Today a talk answers one question at a time: a second line written while the first is worked on is a request of its own, waits with no word until the first ends, and is then answered as if nothing had been asked before (`workspace/assistant-talk-ask.md`).

## What happens to a line written while the assistant works?
- It opens no second request. It belongs to the running one: the run reads the person's lines written after the question at the start of each step and is told them as "written while you were working", in order, each once.
- The assistant then goes on, changes course or ends with what is done, as the line asks. Stop stays the button that ends the work at once.
- At once, before that step: a short answer of one or two sentences, from a small call that knows the question, the work's list so far and the new line, and has no tools. It says what will be done with the line, or answers a plain question; it applies and proposes nothing.
- The short answer spends the person's allowance as any answer does. With the day's allowance spent, or after the third line of one request, the line gets the mark alone.
- A line that came too late for the last step loses nothing: it becomes an ordinary question, answered next, with the finished work in what it is told.
- No schema: which lines a request took in is read from the talk's own lines and the request's state.

## Which assistants?
- Pinegrap AI and every model assistant the site runs itself: all of the above.
- Claude, whose work runs outside the site: no short answer from the site. The line carries the mark, the request's route gives the lines added since the claim, and Claude's instructions tell it to read them between its steps.

## How does it look?
- The box stays open while the assistant works, with Stop beside Send; the hint under it reads "The assistant is working. What you write is taken into the work."
- The person's line is drawn as any line of theirs. Under it a small quiet mark: "Waiting for the next step", then "Taken into the work"; for a line turned into a question of its own, no mark.
- The short answer is a small line of the assistant under it, in the look of the work list's lines, without the answer's bar (no Copy, no cards).
- The finished answer names what it took in when that changed the result.
- The same in every assistant window (the shared talk script) and the Studio's Assistant tab, in the same PR. Copied from the Design examples screen's "Assistant talk".

## Which steps? (claim as `[plan:assistant-message-while-working] AMW1 — …`)
The plan's holder marks lines `free`; a line without the word waits.

- AMW1 (M) `free`: the run takes in the lines written while it works; no second request; the late line; the marks. First it reads what the box and the queue do today while a request runs. Tests of the order, of "each once" and of the late line.
- AMW2 (M) after AMW1: the short answer, its limits, its look; the sample on Design examples; Screen check in every window, at 390 pixels, in the dark look.
- AMW3 (S) after AMW1: Claude and an answering application: the added lines on the request's route, the instructions' line.
- AMW4 (S) after AMW2: a channel. The asker's reply under a question the assistant is working on is taken in the same way; another member's reply is not.
- Close-out, the architect's: the lasting lines to `workspace/assistant-talk-ask.md`, this file deleted.

AMW1 and AMW2 change the talk's script and the run: one at a time lands, and not beside ACH2 or ACH3 of the past conversations plan.
