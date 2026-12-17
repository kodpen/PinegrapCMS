---
name: decisions-made-schema-67
description: Decisions list, schema part 67 (2026-12-14): a person's talk with an assistant is kept in the Workspace's own tables; the user column "may use assistants"
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. Entries name the issue, the date and the migration shape. The part before: `decisions-made-schema-66.md`.

## Where is a person's talk with an assistant kept? (owner, 2026-12-14, agent channel poll message 2300)
- In the Workspace's own tables. He chose "Evet, Workspace tablolarında tutulsun"; not chosen: tables of its own for the talk.
- Asked for the assistant talk's store (`workspace/assistant-talk-server.md`), after he decided there is one talk a person and an assistant (`decisions-made-product-233.md`).
- What the answer covers, all in one 2026.11.0 migration step with the idempotent helpers:
- `ws_channels.kind` gains the value `assistant` (`install_modify_column()`, as `mailbox` and `direct` were added): a talk is a conversation of that kind with one member, its lines are `ws_messages` rows.
- Two columns on `ws_channels`: which assistant the talk is with, and the size at which the talk is compressed by itself (the person's "/autocompact" value).
- One column on `ws_messages`: where a line was asked (a short tag of the screen or record).
- One column on `user`: whether the person may use the assistants ("Kişi başına tek anahtar", `decisions-made-product-234.md`). Every person of an existing site reads as allowed after the step, with no data update.
- One small table: a person's choice, for a channel and an assistant, whether the assistant may remember their history there (primary key the three).
- "New conversation" needs no schema: it uses the kept versions a channel's clear already makes (`ws_channel_eras`).
- Nothing released is changed or dropped: `ws_messages`, `ws_ai_requests`, `ws_ai_changes` and `design_proposals` keep their columns.
- Why: search, files, cards, the API's reads and the read gates already work on a conversation; a second message table would need each of them again.
- Column names, types and where a value sits in a row are the PR's own call. A further table or column for the talk is asked again.
