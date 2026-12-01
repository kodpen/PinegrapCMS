---
name: first-use-dead-ends-steps
description: Plan first-use-dead-ends, steps FU1 (the Workspace's direct messages) and FU2 (the File Manager's New menu and the editor's close question): what each draws, the texts, tests, screen check
---

## Where is the plan?
- `first-use-dead-ends.md`. The screens today: `workspace/direct-messages-screen.md`, `platform/office-new-files.md`, `ui/editor-save-keeps-window.md`.

## FU1: the door while "Chat" is off
- Workspace on, "Chat" off, the person may open Site Settings: the list keeps its "Direct messages" head with one row under it, "Direct messages are off. Turn on Chat", which opens Site Settings › Contact on the Chat switch. Anyone else sees what they see today.
- The Chat switch's text (`includes/settings/contact.php`) becomes "Team members write each other direct messages, and visitors chat on the site when the bubble is on. Off, no chat and no direct message shows anywhere."; Site Settings' search finds the switch by "direct message" and "direkt mesaj".

## FU1: inside a direct message
- "New direct message" with nobody else in the team: "There is nobody else in the team yet." and, for a person who may add users, the link "Add a user"; a search without a match keeps "Nobody found.".
- The person card opened from the head or from a name shows what it shows in a channel: its request is classed as a message action (`ws_direct_action_classes()`) or reads no channel. A test names the action.
- The bell menu offers "Tell me about every message" and "Never" only; a kept `mentions` choice is drawn as the one it behaves as there. The API is not changed.
- Turkish: "direkt mesaj" wherever the Workspace says it (the refusal and its kin say "doğrudan mesaj" today); `php tools/tr_add.php`.
- The `/` list: in a direct message a row's description says "this conversation" and wraps to a second line instead of being cut, at 1,440 and 390 px.

## FU1: tests and screen check
- Pure: the door by the two switches and the right; the picker's empty text by team size and right; the card's action class; the bell's rows by channel kind; the command rows' text by kind.
- Sandbox: "Chat" off then on, as an administrator and as a manager; a team of one, then of two; a message sent, the card, the bell, `/`; 1,440 and 390 px, light and dark. Memory: `workspace/direct-messages-screen.md`.

## FU2: the New menu
- Rows named one way, in Title Case (`ui/explorer-tour-texts.md`, its tour texts reworded with them): "New Folder", "Upload Files or Folders", "New File" (today "Create File"), "New Spreadsheet", "New Document", "New Image", "New Presentation", "New Page" for the designed page (today "Add Page"), "New Page (Legacy)" for the old page screen in its place. "Create Backup" and "Short Link" stay; inside the catalog the rows keep what they open.
- "New File" opens the name window the other rows use, the ending shown, ".txt" when none is typed; a typed ending the file types allow is kept. `create_file.php` stays at its own address.
- For every row: when the stored name differs from the typed one, the notice says "Created as {name}.".

## FU2: the close question
- The file window's editors (text, Word, Excel) closed with a change: the body says "Your changes to {name} are not saved.", the buttons are "Save and close" (primary), "Close without saving", "Cancel". "Save and close" saves as Save does and closes only after the save answered; a failed save keeps the window and says why.
- The Artifact Canvas's own question is not touched.

## FU2: tests and screen check
- Pure: the notice's text by typed and stored name; the menu's rows by folder kind and right; the question's buttons.
- Sandbox: each row once with a Turkish name; a text file, a .docx and an .xlsx changed and closed by each of the three buttons, one save made to fail; 1,440 and 390 px, light and dark. Memory: `platform/office-new-files.md`, `ui/editor-save-keeps-window.md`, a file for the New menu under `ui/`.

Related: docs/memory/plans/first-use-dead-ends.md
