---
name: questions-one-after-another
description: The Workspace's ask() keeps one dialog: a question asked while another is open or closing waits its turn in askQueue and opens after it, in the order asked; what a caller may not do
---

## What happens to a question asked while another is open?
- It waits: `ask()` (`assets/js/workspace.js`) puts it in `askQueue` and opens it once the one before has closed, in the order asked. Each promise gets the answer to its own question. Every Workspace script asks through this one function (`kit.ask()`, `h.ask()`, `K.ask()`).
- Before #22693 the second question wrote its text into the open dialog and the first was answered "no" without a word: of two Timeline bars dropped quickly on days off, the first went back unasked.

## When does the next one open?
- In a task of its own after `hidden`, not in the listener: the focus is back where the first question was asked from and its answer has been handled, so the next question gives the focus back to the same place. `askUp` stays true until then, so a question asked in between goes behind the ones waiting.
- With nothing open `ask()` fills and shows its dialog before it returns, as before.

## What may a caller not do?
- Change the dialog after calling `ask()`: it may still hold somebody else's question. The other answer's words go in `options.cancel` (Cancel the run's "Keep running" does).
- Wait for a second question inside `options.run`: the first stays open until `run` ends, and the second waits for it to close. No caller does.

Related: docs/memory/ui/dialog-focus-on-open.md, docs/memory/workspace/workspace-walk-small-faults.md
