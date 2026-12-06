---
name: workspace-guest-link-other-room
description: A guest link opened in a browser already in another guest room (#13632): which link asks, what "Open this conversation" and "Stay in the previous one" do, the link spent only when chosen
---

## What does a claim do while the browser holds a guest session?
- `ws_guest_claim_choice()` (`includes/workspace/guests.php`) decides, from the held session (`ws_guest_context()`) and the new link:
- That guest's own link (the same `ws_guests` row): the browser goes on in its room; the link is not spent.
- A link that would be refused (one-time and already used, expired, ended, unknown): the browser goes on in its room; no offence counted, as before.
- Another guest's link that would be taken: nothing is claimed; `ws_guest_handle()` answers `status: ask` with the question, and the link stays unspent.

## What does the guest page show for `ask`?
- In place of the conversation, where a refused link's line stands: "You are in another conversation in this browser. If you open this one you leave the other; to go back to it you will need a new link."
- **Open this conversation** (primary): `claim` again with `switch: 1` (`ws_guest_switch_asked()`). The new link is claimed as a first visit; once it is taken, the held session's row gets `ended_at`, so the old cookie value opens nothing. A link spent meanwhile by another browser is refused and the old session is kept.
- **Stay in the previous one**: `hello`; the room the cookie holds opens, the new link stays unspent for later or another browser.

## What stays as it was?
- The cookie keeps one session; no schema change, no setting.
- `ws_guest_open` (10 opens a minute) counts every claim, the asked one and the chosen one; the question is no offence.

## Why?
- Owner (2026-12-05): the person chooses (decisions list, workspace part 60). Before, the claim asked `ws_guest_context()` first, so the browser was shown room A again and B's link stayed unspent with no word why.
- Tests: `tests/workspace_guest_other_room_test.php`.

Related: docs/memory/workflow/bug-hunt-areas-workspace-guests.md, docs/memory/workspace/workspace-guest-request-input.md
