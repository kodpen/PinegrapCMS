---
name: poll-other-words-lines
description: The "Other" field of a poll or an agent question: Enter sends, Shift+Enter starts a line, one to four lines high, 255 characters with a break as one; who shows the breaks
---

## Which key sends the words of "Other"?
- Enter, Ctrl+Enter and Cmd+Enter send. Shift+Enter starts a new line and never sends. The Enter that ends a word of an input method (`isComposing`, in Safari `keyCode` 229) sends nothing. As in the message box.
- On a touch screen Enter starts a line and the Send button sends, also as in the message box.
- `wordsKeySends()` in `workspace.js`, its twin `enterSends()` in `workspace_guest.js` (there the message box asks it too). One test runs both: `tests/workspace_question_cards_test.php`.
- Symptom (#20871, fixed by #20872): Shift+Enter sent half a sentence, and an agent's question cannot be answered again.

## How is the field built?
- `wordsField()` (`.ws-words`) draws it in the poll, in the agent question's box and in the stack's card; the guest's page has its own (`.pg-guest-words`). A text area one line high that grows to four, then scrolls: `field-sizing: content`, and a height set by script where the browser has none (Firefox).

## What is kept?
- `ws_poll_other_text()`: every kind of line end becomes `\n`, spaces within a line fold into one, several empty lines into one. At most 255 characters, a break counting as one, as `maxlength` counts it.
- An API client that sends `\r\n` has both counted by the route's own limit, before the cleaning.
- Answers written before are one line and read as they did.

## Who shows the breaks, and who one line?
- Breaks: the opened answer line, the question's answered box, the voters' words under the "Other" row (`words` of an anonymous poll too), the voter's own field, the API (`voters[].text`, `my_text`, `answer`) and what the asking agent is told.
- One line: the closed answer line and its stored words, the decision line of the memory index, the channel export.

Related: docs/memory/workspace/poll-option-parts.md, docs/memory/workspace/poll-box.md, docs/memory/workspace/poll-agent-question-box.md, docs/memory/workspace/agent-question-stack-cards.md
