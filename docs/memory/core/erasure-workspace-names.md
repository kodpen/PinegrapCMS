---
name: erasure-workspace-names
description: What an erasure replaces, deletes and lists in the Workspace (channel names, guests, own lines, messages, tasks), why e-mail, SMS and WhatsApp conversations stay, and when guest sessions are deleted
module: privacy_workspace_names, privacy_names_left
---

## Which names in the Workspace are replaced?
- Only what the software wrote (`includes/fn/privacy_workspace_names.php`, entries `ws_channels`, `ws_guests`, `ws_own_lines`), by "Deleted customer": the name of a channel made from the contact's name, numbered or not; the guest's part of "Guest · name · topic"; the guest's name; the Workspace's own lines in the person's rooms.
- A room is the person's by its contact or its customer (contact, account, current account), never by the name. The tie to a contact or an account is cleared, the one to a current account stays, because the account stays.
- Two open channels never share a name, so a second one is numbered.
- Order: own lines and sessions, then channels (`last` 1), then guests (`last` 2): the lines and a channel's name are read from the guest's name, the rooms from the channel's tie. An erasure finished later finds the guests by the kept ids (docs/memory/core/privacy-erasure-can-be-finished.md).

## What is listed instead?
- What people wrote or named: a channel's name, topic and summary, messages, forwards, voice transcripts, questions to the assistant, MCP calls, tasks and their notes, every memory (of a person's own only whose it is: `person-assistant-memory-privacy.md`), blocked senders, and guests of other rooms with exactly this name. Kinds: `pg_privacy_ws_names_left_kinds()`.
- Each kind but the guests is read for the person's e-mail address and phone numbers as well as the name (#22922): "call back ada@…, 0532 …" in a task names nobody. Before, only the memory was, so such a task or message stayed without being listed. A number is known only where the person's record gives it with a country.
- Rows of Data tables and rows in their bin (`pg_privacy_tables_left_kinds()`, #23279): a register filled from a file holds the name, address and number as typed cells, which the erasure leaves; before, nothing named the table. First and last name in two columns are not read as one name. Tables that go with the person's account are left out.
- "… left the channel: the account was deleted" outside the person's rooms is listed too: no id ties it to them.
- The kinds are linked for Manager and above; a private channel is named by its number alone and opens only to its members.

## Why do e-mail, SMS and WhatsApp conversations stay?
- Owner (2026-12-26, poll 555): one rule for the three: the conversation stays in the channel with name, address or number and text; the business keeps its record of what was agreed. Only the raw row in `whatsapp_inbox` is erased.
- The erase screen, the card "Where the name may still stand" and a request's Answer tab say so in one sentence when the person has such a conversation (`ws_conversations` of the scope).

## When are guest sessions deleted?
- 30 days after the session ended, for everyone: by hand, by its link's end, or, without one, 30 days unused and 30 more. `ws_guest_sessions_sweep()` in the Workspace's recurring job, no switch; it runs with the Workspace switched off too.
- An erasure deletes the sessions of every guest in the person's rooms at once.

Related: docs/memory/core/privacy-copied-texts.md, docs/memory/core/personal-data-erasure.md, docs/memory/workspace/mail-phone-decisions.md
