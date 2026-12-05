---
name: bug-hunt-areas-agent-activity
description: Bug hunt of the Workspace Agents card activity (2026-12-05, #13598): four fixes to Ask again, Cancel and the counts, what read clean, what is left
---

## Which area was it?
- The Agents card's activity per app and model agent: `includes/workspace/agent_activity.php`, drawn in the Site Settings drawer (`ws_settings_agent_drawer()`), its buttons run by `includes/settings/workspace_assistants.save.php`. PR #13598. The memory of the area: `workspace/agent-activity.md`.

## What was fixed?
- Ask again: a person who asked and then left the channel, lost it, or saw it archived could still queue a new request there in their name. Now the button shows and the retry runs only while `ws_can_post_channel()` holds; else "You cannot write in this channel."
- Ask again: the failed line kept its button after a retry, so each press queued one more request on the same message. Now a newer waiting request of the agent on that message (`ws_agent_activity_asked_again()`) hides the button and refuses the retry.
- Counts: an app agent's older `app:<id>` key is also an API application's proposal key, so proposals of the application sharing its id were counted as the agent's answered requests and in its hourly brake. Now `ws_agent_activity_where()` takes `app:<id>` rows only on a message, as the API's agent filter does.
- Cancel: it updated the request itself and left a flow's agent box waiting on it until the box's hourly look. Now it goes through `ws_agent_request_cancel()`, which settles the box at once.

## What was read and found clean?
- The buttons' rights (`ws_agent_activity_actions()`), the request lookup by both key shapes, the kept-message refusal of Ask again, the brakes, Knock now on a push door only, the place hidden from a reader of no access, the token sums and the monthly limit check.

## What is left?
- "Next wake" shows for a paused agent, whose schedule no tick moves on, so the time can lie in the past. Showing it or not is a behaviour question.
- Knock now on a request held while its message is edited says "The push door was knocked." though the knock waits for the hold.
