---
name: first-use-dead-ends
description: Plan (owner 2026-12-01): dead ends met on first use: direct messages' door, the File Manager's New menu, an editor closed unsaved, Delete asked in the browser's box; steps FU1 to FU3
priority: 6
---

## What is asked?
- Owner (2026-12-01, agent channel message 249): "mantıksal bulguları, kullanıcı deneyimi sorunlarını algıla daha iyisi nasıl olurdu tespit et, bugün için iyileştirmek iyi olurdu dediğin şeyleri geliştirt ve plan olarak ekle"; "kanallarda direkt mesaj da test edilmeli".
- The tour of dev.pinegrap.com that day found places where a person stops without knowing why. This plan holds the ones that need no decision.

## What was seen?
- Direct messages cannot be found while "Chat" is off: the Workspace's "+" opens only New channel, no section, no hint; Site Settings' search answers "direkt mesaj" with "No matching setting"; the Chat switch's text does not name them.
- "New direct message" in a team of one: "Nobody found.", nothing to do next.
- The person card opened in a direct message shows the refusal "A direct message takes messages only." as its body.
- The bell menu of a direct message offers "Only when I am mentioned", where nobody can be mentioned.
- Turkish has two words for it: "Direkt mesajlar", "Yeni direkt mesaj" and "Doğrudan mesajda…".
- The `/` list in a direct message cuts its descriptions and says "this channel".
- The File Manager's New menu names its rows three ways ("New Folder", "Create File", "Add Page"); "Create File" makes `Yeni_dosya.txt` at once while the rows beside it ask for a name first; a typed "Toplantı notları" is stored as `Toplanti_notlari` and nothing says so.
- Closing the file window's editor with a change asks with an empty body and two buttons, "Cancel" and "Close without saving": to keep the change the person must cancel, save, then close.
- "Delete" on Edit User asks in the browser's own box, while a list's "Delete Selected" asks in the panel's dialog.

## Which rules stay?
- Direct messages are on while "Chat" is on (`plans/chat-direct-messages.md`); only the way to the switch is added.
- Save only saves and the window stays open (`ui/editor-save-keeps-window.md`); "Save and close" is a button of the close question alone.
- File names stay ASCII (`pg_ascii_file_name()`); a shown title beside the name would need a column and is not in this plan.

## Which steps?
- FU1 (M) the Workspace's direct messages: the door while "Chat" is off, the empty picker, the person card, the bell menu, one Turkish word, the `/` list. Opened on a sandbox.
- FU2 (M) the File Manager: the New menu's names, "New File" asking for its name, the stored name said, the close question with "Save and close". Opened on a sandbox.
- FU3 (M) a single record's "Delete" and its kin ask in the panel's own confirm dialog, not the browser's box (`backend.src.js`'s three `data-confirm-content` handlers). Opened on a sandbox.

## How are they given out?
- Each step is one worker and one PR; the three share no screen and wait for nothing. Details: `first-use-dead-ends-steps.md` (FU1, FU2), `first-use-dead-ends-steps-2.md` (FU3).

## What waits for the owner?
- Asked as polls in the agent channel on 2026-12-01; a step is added here on a yes: the Create User notice that shows a password when "Notify User" is off; the product screen's name field ("Short Description" today) and its place; a site-wide choice of kilograms and centimetres.

## Close-out
- The architect deletes this plan and its steps file once the steps have landed; the lasting rules are written by the steps' own PRs.

Related: docs/memory/plans/first-use-dead-ends-steps.md, docs/memory/plans/first-use-dead-ends-steps-2.md, docs/memory/plans/chat-direct-messages.md
