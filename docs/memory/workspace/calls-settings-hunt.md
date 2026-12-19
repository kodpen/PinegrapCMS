---
name: calls-settings-hunt
description: Bug hunt of the Workspace Calls settings (#16770): what was fixed (STUN transport, trimmed secret, sixth address, case, user length), what read clean, what was left (#16776)
---

## What did the hunt of 2026-12-19 fix?
- A STUN line with `?transport=udp` was saved; Chromium then refuses to build any RTCPeerConnection, so every call of the site failed. The card refuses it, and the ICE list leaves out such a line stored earlier (`calls-settings.md`).
- A secret typed with a space around it was saved as typed but read back trimmed: the members' credentials were signed with another secret than the relay's, while "Test the connection" (signed with the typed one) said the relay worked. The save and the test trim it.
- A sixth valid address was refused as "Not a STUN address: …"; it now reads "At most 5 addresses can be entered here." (`ws_call_ice_lines_error()`).
- The same address in another case took a second of the five places; the lines are kept in small letters.
- The relay user had maxlength 64 in the box only; the save and the credentials keep 64.
- Tests: `tests/workspace_calls_settings_hunt_test.php`.

## What read clean?
- The save runs after the settings pane's token check (`settings_pane.php`) and `pg_settings_may_open()`; the test action `ws_calls_test_ice` is a workspace action whose token api.php checks.
- Who changes what: the switch and STUN with the Workspace settings right, the relay for role 0 only (Designer 1 not), the test's relay credentials too.
- The secret: never in the stored JSON, the card's markup, the audit row (`kept`/`removed`/`replaced`), the Site Log line, the API or MCP routes; the settings pane keeps no posted value in the session; reseal lists it.
- Clearing on purpose: "Remove the stored secret" clears it, refused while relay addresses stay; an empty box keeps it.
- Credentials: `<now + 6 h>:<user>`, HMAC-SHA1 base64, only with a granted start or join, the screen config STUN only.

## What was left?
- #16776: a call longer than 6 hours kept the credentials of its join, so a later connection that needed the relay was refused. Fixed: the live call's read renews them (`calls-settings.md`).
- Firefox's reading of `stuns:` and of a host with an empty label (`a..b`) could not be tried; Chromium accepts both.

Related: docs/memory/workspace/calls-settings.md, docs/memory/workspace/calls-hunt.md
