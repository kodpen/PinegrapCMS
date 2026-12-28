---
name: flow-assist-box-hunt
description: Bug hunt of the flow box "Complete with an assistant" (flow_assist_box.php): what was fixed, what was read and found sound
---

## What was fixed?
- An instruction of only no-break or zero-width spaces (U+00A0, U+200B, U+FEFF, soft hyphen) passed `trim()`: the box published and the job ran with no instruction. `ws_step_assist_blank()` (spaces, `\p{Z}`, `\p{Cf}`) now decides "needs the instruction".
- Chosen deciders were never checked: a flow published with deciders deleted, gone from the team or not writing in the report channel, and every proposal waited until "Closed unanswered.". `ws_step_assist_check()` now refuses, at publishing and as it runs, with `ws_step_assist_deciders_refusal()` (pure): "Everyone approves" needs each person to write in the channel, "One of them" needs one. The sentence names the person (`#<id>` for an account gone).
- Tests: `tests/workspace_flow_assist_box_hunt_test.php`.

## What was read and found sound?
- Normalize: unknown mode/assistant/memory kind fall to defaults; memory ids deduplicated and cut (20, one for One); a memory entry gone or unreadable is refused at the check with its number.
- Hours: over midnight belongs to the start day; the same time twice is the whole day; `date()` in the site's zone, so a DST day still compares wall-clock minutes. A time not HH:MM becomes 00:00 in PHP and in `hoursOf()` alike (the canvas's time field always sends HH:MM). No day chosen: changes only propose (documented in `workspace-flows-assist-limits.md`).
- Tokens: 0, negative, text fall to none; huge numbers are held to 10,000,000. A share counts only for Pinegrap AI and a number only for the others; the tab draws the kind of the chosen assistant, so a kept value of the other kind shows as none and runs as none.
- `ws_step_assist_key_job()` takes only `assist:` with 1-10 digits; outputs' counts are typed `number`.

## What is left for another task?
- The API's flow save (`api_flows.php`) was not read here: an open hunt PR held it.

Related: docs/memory/workspace/workspace-flows-assist-box.md, docs/memory/workspace/workspace-flows-assist-deciders.md (the deciders checked at publishing: this file), docs/memory/workspace/workspace-flows-assist-deciders-unread.md (a decider who may not read the records)
