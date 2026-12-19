---
name: calls-settings
description: The Calls card of Workspace settings (CL6, #10608): off until turned on, STUN addresses, the TURN relay with its sealed secret, member-only time-limited credentials, the browser's connection test
---

## Where is the card and who changes it?
- Site Settings › Channels (`workspace_channels`), card `pgset-ws-calls` "Calls", after Link previews; saved with the pane's Save (`ws_calls_settings_save()` from `workspace_channels.save.php`).
- The switch and the STUN addresses: anyone with the Workspace settings right (`ws_calls_settings_allowed()`). The relay (TURN) part: an administrator only (`ws_calls_turn_allowed()`, role 0, as other services' keys); for others it is drawn disabled and a posted value is ignored.

## Where are the values kept?
- No schema: config_text `ws_calls` holds JSON `on`, `stun` (list), `turn_url` (list), `turn_user`, `background` (the "Background effects" switch, `calls-background.md`); `ws_calls_turn_secret` holds the relay's shared secret sealed `<ciphertext>:<iv>` (`encrypt_string_with_iv()`), listed in `pg_reseal_registry()`.
- Nothing stored reads as off: an upgraded site, and a new one too (no install seeds the row), has no call buttons until the switch is turned on.

## What does off do?
- `ws_calls_on()` false: the screen config has no `calls` part, so `PGWsCalls` draws no call button; `ws_call_start()` and `ws_call_join()` refuse with "Calls are turned off under Site Settings › Channels › Calls." before any other check (the guest page's join too).

## Which STUN and TURN addresses are taken?
- The checks of the boxes, the default STUN, the typed secret and the relay user: `calls-settings-addresses.md`.

## Who gets the relay's credentials?
- Only a call's member: the answer of a granted `ws_call_start` / `ws_call_join` (panel) and `call_join` (guest page) carries `ice` from `ws_call_member_ice()`, and a live member's read renews it (below); the browser uses it for its connections (`mine.ice` in `workspace_calls.js`).
- The screen config's `calls.ice` (every Workspace reader) is STUN only (`ws_call_ice_servers()`).
- TURN REST scheme: username `<now + WS_CALL_TURN_LIFE>:<user or "pinegrap">`, credential base64(HMAC-SHA1(secret, username)); `WS_CALL_TURN_LIFE` 6 hours. Fits coturn's `use-auth-secret` / `static-auth-secret`.

## How are the credentials renewed during a long call?
- The browser sends `ice_until` (the expiry in its TURN username, `iceUntil()`, 0 without a relay) with every `ws_call_sync` / guest `call_sync`; when `ws_call_ice_renew_due()` says it is within `WS_CALL_TURN_RENEW` (1 hour) of now and the reader is a live member (`member_id` of the live part), the answer carries a new `ice`.
- The browser (`iceRenew()`) puts it in `mine.ice` for new connections and calls `setConfiguration()` on the ones already made, so their next ICE restart uses it.
- Fixed (#16776, PR #PRNUM): after 6 hours a new member or an ICE restart needing the relay failed with "The connection was lost.". Not tried with a real relay; unit test: `tests/workspace_calls_settings_test.php`.

## Is the secret ever shown?
- No. The box is drawn empty with "A secret is stored. Type a new one to replace it."; empty keeps it, "Remove the stored secret" clears it. No API or MCP route, Site Log line or audit row holds it: the audit `after` says `turn_secret` kept, removed or replaced.

## What does "Test the connection" do?
- In the browser: action `ws_calls_test_ice` (settings right; relay credentials only for an administrator, from the typed secret or the stored one) answers the ICE servers of what the boxes hold, unsaved; the page gathers candidates for up to 8 s and says whether STUN gave a public address (srflx) and the relay a relayed one.
- A refusal of the server shows its own sentence; a lost request or an answer that is not JSON says "Something went wrong. Please try again.", never the browser's own text (#16303).

## What could not be checked?
- No real TURN server or two browsers in the sandbox; unit tests: `tests/workspace_calls_settings_test.php`.
