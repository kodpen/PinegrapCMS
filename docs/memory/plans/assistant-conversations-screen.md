---
name: assistant-conversations-screen
description: Screens of plans/assistant-conversations.md in words: the talk after New conversation, the Conversations list and its rows, reading a past one, Continue, "Continue with", the delete confirm
---

## Where do the parts come from?
- The Design examples screen (`design_examples.php`): list rows, the `.menu`, the small confirm, the danger confirm, the empty state. The PR names the section each part was copied from; a part it lacks is asked of the architect.

## What does the talk show after New conversation?
- The talk's empty state, as on a first visit. No mark row, no "Previous conversation" fold.
- The head gets an icon button "Conversations" (a clock, with a tooltip) before More; More lists "Conversations" first. Commands: `/history` opens the list, `/resume words` opens it searched, `/delete` asks to delete the conversation of now; `/clear` stays New conversation.

## How is the list put together?
- It takes the talk's body in the same window, never a modal: a head "Conversations" with a back arrow, a search field "Search conversations", then the rows under "Pinned", "Today", "Yesterday", "Last 7 days" and month names. 30 rows, then "Show earlier".
- The conversation of now, when it has lines, is the first row with the badge "Now".
- A row: the assistant's picture (20 px), the name on one line, under it where it was mostly asked ("Orders"), the line count and the day. A click opens it to read.
- A row's "…" menu: Continue, Continue with (the other assistants the person can talk with), Rename (in place, Enter saves), Pin or Unpin, Save as note, Delete (red, last).
- Searching: under two characters nothing is asked; a hit row shows the line's excerpt with the words marked.
- Empty: "No earlier conversations yet. New conversation starts a clean one and keeps the one before here."
- The list's own "…": "Delete all conversations".
- Keyboard: rows are buttons, Escape goes back to the talk, the focus returns to the button that opened the list.

## How is a past conversation read?
- Its lines as they were, cards with their state, nothing to press on a line. On top a strip: the name, the day, the assistant.
- In place of the writing box one bar: "Continue this conversation" (primary) and "Back to now".

## What does Continue do on screen?
- The same assistant: no question. The lines stand above a mark row "Continued · Today 15:20", the writing box is live, the ring shows what the conversation takes.
- Another assistant: a small confirm, "Continue with Claude?", "This conversation is sent to Anthropic so that Claude can read it.", buttons "Continue with Claude" (primary) and "Cancel". The provider's name comes from the assistant's setup; for Pinegrap AI: "to your Pinegrap AI service". Then the window shows that assistant's talk with the conversation above the mark row.
- Where the person may not use that assistant it is not listed.

## What does Delete ask?
- The danger confirm, "Delete this conversation?": "Its 42 lines, the files you sent in it and the proposals that were not applied are deleted for good." and "Kept: 3 files saved to Files or Artifacts, the changes that were applied and the Site Log." Buttons "Delete for good" (danger) and "Cancel". Then a toast "Conversation deleted"; no undo.
- Deleting the conversation of now leaves the empty state.
- "Delete all conversations" is the same confirm with the count; its button reads "Delete 37 conversations".

## What is tried on the sandbox?
- The panel's column docked and over the page, the canvas window, the dashboard card, the Studio's tab; 375 px; light and dark; a list of 200 conversations for its speed, as the last check.
