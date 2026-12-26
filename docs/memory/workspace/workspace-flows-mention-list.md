---
name: workspace-flows-mention-list
description: The flows in the "@" list of a channel composer: which ones are offered, where the names come from
---

## Which flows does the "@" list offer?
- The live flows whose start "When the flow is mentioned in a channel" names this channel, by name, before the people, marked "Starts this flow". Before, the list held people and assistants only, so a flow's name had to be known by heart.
- `ws_flow_mention_picker()` (flow_mention.php) gives the names with the channel (`mention_flows` in channels.php); empty for a guest room, an archived channel and a direct talk, and no flow is read while none waits for a mention.
- A pick writes `@` and the name as plain text, which is what `ws_flow_mention_pick()` reads on send ([[workspace-flows-mention-start]]).

Related: [[workspace-mention-picker]]
