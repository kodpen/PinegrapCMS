---
name: calls-settings-addresses
description: The Calls card's boxes (calls_settings.php): which STUN and TURN lines are taken, the default STUN, the relay that needs a secret, how the typed secret and the relay user are kept
---

## Which STUN and TURN addresses are taken?
- `ws_call_ice_lines()`: one a line (comma or space also split), kept in small letters and once, `stun:`/`stuns:` or `turn:`/`turns:` host or [IPv6], optional port 1-65535; `?transport=udp|tcp` only on a relay address. Five at most each.
- A STUN row's query part (`?transport=…`) is dropped by `ws_call_stun_line_trim()`, called inside `ws_call_ice_lines()`, so the save and the read of stored rows trim alike: the card saves and shows `stun:host:port`, never refuses it. A STUN URI has no query part, and Chromium refuses the whole list with one.
- Architect (2026-12-19): a STUN row with a query part is trimmed on read and save, not refused or left out, so the site keeps its own server and never silently falls back to Google's.
- A bad line refuses the card's save and marks its box with "Not a STUN address: …" / "Not a relay address: …"; a sixth valid one with "At most 5 addresses can be entered here."; nothing of the card is written.
- `ws_call_ice_servers_from()` checks the stored lines again: one saved before a check existed is left out (a STUN row with `?transport=` is trimmed, not left out), not handed to the browser.
- Empty STUN: `WS_CALL_DEFAULT_STUN` (`stun:stun.l.google.com:19302`), named on the card as Google's service the browsers reach.
- A relay address without a stored or typed secret is refused ("A relay needs its secret.").
- While no relay address is entered, a line under the relay fields says about one pair in ten cannot connect directly and needs one (#16011, `calls-failures.md`).

## How are the typed secret and the relay user kept?
- The typed secret is saved trimmed, as it is read back; spaces alone count as nothing typed. The relay user keeps `[A-Za-z0-9_.@-]`, 64 at most (`WS_CALL_TURN_USER_MAX`).

Related: docs/memory/workspace/calls-settings.md, docs/memory/workspace/calls-settings-hunt.md
