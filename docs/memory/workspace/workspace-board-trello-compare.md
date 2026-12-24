---
name: workspace-board-trello-compare
description: The channel Board against Trello (2026-12-03): what was taken, extended or left and why, what a Trello import keeps, and how it may be said in public
---

## How far can the Trello side be trusted?
- Read from web searches on 2026-12-03; Trello's and Atlassian's own pages could not be opened from a cloud session, so its plans and prices are approximate. Nothing here is quoted in public text without a check on trello.com.

## What does Trello offer?
- A board of free lists with cards: description, checklists, due date, members, attachments, comments, colour labels, covers.
- Paid tiers (about 5, 10 and 17.5 dollars a user a month): custom fields, checklist items with a person and a date, card mirroring, list colours; Calendar, Timeline, Table, Dashboard and Map views, unlimited automation.
- Automation "Butler" with a monthly count of runs on lower tiers; an Inbox and a Planner; AI features on paid plans and an MCP server. No chat, calls or mail, no orders, customers or products; only in its maker's cloud.

## What did the Workspace take, and where?
- Free columns over the statuses (`workspace-board-columns.md`), colour labels (`workspace-task-labels.md`), a way in from a Trello export (`workspace-board-import-trello.md`).
- Extensions of parts it had: cover and attachments from a task's file tags (`workspace-task-files-cover.md`); a person and a date on a checklist item as a sub-task (`workspace-subtasks.md`).
- Custom fields on the workflow tables' column engine (`workspace-task-fields.md`); a work limit as a column's setting; "Timeline" from the dates and dependencies (`workspace-channel-board-timeline.md`); board templates are channel templates, with "Duplicate" for a card (`workspace-task-duplicate.md`); a read-only share link (`workspace-board-share-link.md`).

## What was left, and why?
- Card mirroring: "Post the card in". Inbox: mailboxes route mail into channels. Planner: two-way calendar sync and the Planning Board. Butler: Flows, with no count of runs. Add-ons: MCP servers and webhooks. Voting: polls. Map view: nobody asked. Saved views: the owner said no on 2026-11-20 (`workflow/decisions-made-product-93.md`).

## What does a Trello import keep?
- Lists (not archived, 12 at most) as columns with a status each; labels (30 at most) with their colour's nearest tone; cards (2000 at most) as tasks with title, description, start and due date, labels, checklists (ticks kept), comments as notes and members matched by hand. Attachments as a "File:" line with the address. Archived cards left out, or "Cancelled" by the preview's switch. Details: `workspace-board-import-trello.md`.
- Custom fields as task fields, with the tasks' values (`workspace-board-import-fields.md`).
- Not kept: covers, stickers, votes, archived lists, the attachments' bytes, Butler rules, Power-Ups. No call to Trello: the board's JSON export is the only source.

## What does the Workspace do that Trello does not?
- Channels with chat, calls, mail and voice; tasks tied to orders, customers and products with customer approval; Flows; assistants and agents as members; time, dependencies, decisions, channel memory; workflow tables; notes; its own server and no price a user.

## How may it be said in public?
- "Bring your Trello board in and go on beside your chat, mail and orders." Pinegrap's public text is English and low-key, and names Trello only where a check on trello.com stands behind it.
