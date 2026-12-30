---
name: volunteer-call-channel-gone
description: A volunteer saves Shift calls with a channel the programme no longer offers: the switch is saved, the stored channel stays, and their page says the channel was not changed
module: volunteer_messages, volunteer_page_view
---

## What does a volunteer read when the channel they pick is no longer offered?
- Their page was open while a coordinator took the channel out in Set-up. The "Shift calls" switch is saved, the stored channel stays, and an error notice says both: the choice was saved, the channel was not changed. Before, they read "Your shift calls choice was saved." alone (issue #23671).
- The same on both pages that post to `volunteer.php`: the signed link and "My volunteering" in My Account.

## Which answer carries it?
- `pg_volunteer_calls_save()` answers `calls_channel`; `pg_volunteer_answer_text()` words it.
- `calls_saved` stays the answer when nothing picked was left out: no channel posted (one channel, so no list), or the stored channel posted again.

## Which languages have the text?
- All four shipped packs: a volunteer reads it, and the other answers of the page stand in all four.

Related: docs/memory/core/volunteer-messages.md, docs/memory/core/volunteer-message-reach.md
