---
name: flow-web-address-after-takeover
description: A flow taken over asks once, before it goes live, whether the web address its owner before knew is renewed or kept; its outside address boxes carry a line: the mark, the window, the API
---

## What is the rule?
- Architect (2026-12-26): a secret somebody who left knows is not left in use without a person's word, and it is not renewed behind the back of the system that calls it. So a take-over (`flow-owner-takeover.md`) neither renews nor clears the web address: the new owner says which.

## When is it asked, and what are the answers?
- Before a version whose start box is "When a web address is called" goes live, once after each take-over: in Publish's window, and in Resume's where the version is the person's own.
- "The owner before knew this flow's web address." with "Renew the address" (primary) and "Keep the address", a sentence under each; no other button goes on. Cancel and Escape publish nothing. Another start box asks nothing, and the answer stays owed.
- The answer is one Site Log line: who, which flow, renewed or kept, never the address.
- "The owner before knew this address" stands under Web address in the start box's settings until the address is renewed, after "Keep the address" too.

## What of the outside addresses its boxes call?
- Architect (2026-12-26): after a take-over every "Call a webhook" and "Check a web address" box carries a quiet help line under its address until the new owner publishes: "The owner before knew this address. If it holds a secret, renew it at the service." Nothing is renewed or asked; only the outside service can renew it.
- A webhook box whose Message is filled says "this address and what is sent with it"; it has no headers, and a web check sends nothing of its own.
- The line goes at once when the address is changed: the canvas compares it with the published version's box (`outsideKnown()`).
- With a web start, the question also counts those boxes; without one nothing is asked.

## Where is it kept?
- `includes/workspace/flow_web_known.php`, loaded where it is asked. One mark a flow in `config_text`, `ws_flow_known_<flow id>`, of words, never an address: `owed` from the take-over on, `kept` after that answer, neither once the web address is renewed; `boxes` from the take-over to the first publish. It goes with the flow's deletion; a copy has its own id and carries none. No schema; not under `ws_flow_web_`, whose rows are all sealed (`pg_reseal_registry()`).
- `ws_flow_web_answer_check()` stands last in `ws_flow_publish_check()`, so every door meets it: 422 with the field `web_address` until the call carries `renew` or `keep`. Doors with no window (a template's "Publish now", Pinegrap AI, a board's ready rule) are refused with the sentence.
- `ws_flow_web_answer_write()` runs before the flow is live, so an address to be renewed never starts the new owner's flow. The mark is claimed, so of two requests one renews. An answer nobody asks for is passed over: a call sent twice does not renew twice.

## What does the API say?
- `web_address` (`renew` | `keep`) on `POST /workspace/flows/{id}/publish` and `/resume`, the person's own team devices session alone; `known_before` on the address read (`workspace-api-flow-web-address.md`). `outside_known_before` on `WorkspaceFlow`, in the list and on one flow: the `boxes` word.

Tests: `tests/workspace_flow_web_known_test.php`.

Related: docs/memory/workspace/flow-owner-takeover.md, docs/memory/workspace/workspace-flows-web-start.md
