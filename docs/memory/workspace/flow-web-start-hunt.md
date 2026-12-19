---
name: flow-web-start-hunt
description: Bug hunt of the flow start box "When a web address is called" (flow_start.php, includes/workspace/flow_web_start.php): what was fixed in #16838 and what was checked and holds
---

## What was read?
- `flow_start.php` and every function of `includes/workspace/flow_web_start.php`, with the panel action `ws_flow_web_address` (`includes/workspace/actions.php`) and the API's read and renew (`ws_api_flows_web_address*()`, `api_flows.php`). The rules: `workspace-flows-web-start.md`.

## What was fixed (#16838)?
- A JSON decimal such as `1500.0` or `1.5e3` reached the run as `1.5E+3` (`ws_flow_web_float_text()` returned PHP's `%G` form); it is now written out in full, `1500`.
- A flow whose owner's account was disabled still started from its address in that owner's name; `ws_flow_web_start()` refuses it with the 409 of an owner who left, as the calendar feed and API keys refuse a disabled holder (`core/user-disabled.md`).
- A JSON object whose keys were all digits (`{"0":"a"}`) was refused as a list (400).
- The flow's own limits (open runs, starts an hour) answered 429 without `Retry-After`; it is now 60, as the per-address limit.
- An empty `key=` in the address hid a key sent in the `X-Flow-Key` header.

## What was checked and holds?
- The secret: shape check (64 lower-case hex) on both sides, then `hash_equals()`; an array key (`key[]=`), upper case, a long or empty key all fail the shape; another flow's key fails as its secret is per flow. It is not in the run's context, the activity lines or the firewall log (`key` is in `waf_credential_params()`, the path is logged without its query).
- No flow, a binned flow, no address and a wrong key all answer 401 `wrong_key`, a firewall offence; the 60-a-minute count per address is taken before the key is read.
- Shown and renewed only with `ws_flow_for(..., 'edit')` in the panel and `ws_api_flow_editable()` from the person's own team devices session in the API; a renewal overwrites the single sealed row, so the old address ends at once. A paused, draft-only or unpublished flow answers 409 once the key matches.
- Only declared fields reach the run; a list or object is '', a non-UTF-8 text '', a number field keeps "1.500" and "1e3" as sent and empties "1,5"; true is 1, false 0, null ''. A web run's `{{trigger.*}}` are its own fields only, so a field cannot shadow another trigger value.
- GET, HEAD, OPTIONS, PUT answer 405 with `Allow: POST`.

## What is left?
- A demoted owner (role 3) is refused; another start box's handling of a disabled owner was not read (out of this hunt).
