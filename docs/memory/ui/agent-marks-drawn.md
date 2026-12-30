---
name: agent-marks-drawn
description: Which face stands for whom on the panel: round a person, a hexagon a model or an agent, its own character Pinegrap AI and the Site keeper; where Site Settings and the dashboard draw each
---

## Which shape stands for whom?
- A person is round. A hexagon is someone else's model or an agent: its uploaded picture cut to the hexagon, else its provider's mark, else the chip; an unknown provider has the dashed one. Pinegrap AI and the Site keeper have their own picture, whole, never cut.
- No screen picks a file: `ws_agent_face()` answers for an assistant or agent (`workspace/agent-faces.md`), over `pg_agent_mark_file()` (`ui/agent-marks-files.md`).
- `alt=""` where the name stands beside the picture.

## Where does Site Settings › Assistants and agents draw it?
- Through `ws_agent_face_html($agent, $size)` (`includes/workspace/agent_faces.php`), class `ws-agset-face`: a list row at `WS_AGENT_FACE_ROW` (40, the cut with the facet), a drawer's head at `WS_AGENT_FACE_HEAD` (34, the plain cut, class `ws-agset-face-head`).
- The list, "Show all", the drawers of Claude, Pinegrap AI and each agent, Claude's set-up steps, and in the Add window the cards of Claude and of an agent that connects from outside.
- An uploaded picture that cannot be loaded leaves an empty hexagon; no icon stands behind it.

## Which cards and rows there keep an icon, and why?
- Add window: "a model on your own key" (a key: no provider is chosen yet) and "an MCP server" (a plug: it gives tools and is no agent).
- The row "MCP servers", where a server's connection is kept, has the plug. The same server in the list of assistants, where it answers by a name, has the chip.
- The assistant cards of the Site keeper's set-up (`site_keeper_setup.php`) still draw a star tile with the picture over it (`ws-agset-picture`).

## What does the dashboard's Assistant card draw?
- The digest's writer at 2rem, `img.pg-dash-ai-picture`: the server names it, `pg_dashboard_v2_ai_digest_face()` (`avatar`, `avatar_kind` in the digest's data). Claude its mark, a model assistant its picture (`avatar_kind` `agent`, class `ws-hexagon-cut`) or its provider's mark, Pinegrap AI the animated `pinegrap-ai.svg`.
- The gradient circle with the sparkle is gone. The gradient tile in the card's head is the card's own icon, not a writer.

## Which tests hold this?
- `tests/settings_assistants_list_test.php`, `settings_assistants_add_test.php`, `settings_claude_setup_drawer_test.php`, `dashboard_v2_ai_test.php`, `look_examples_test.php`. A test that loads `assistants_list.php` or the card needs `PATH` and `SOFTWARE_DIRECTORY` defined.
