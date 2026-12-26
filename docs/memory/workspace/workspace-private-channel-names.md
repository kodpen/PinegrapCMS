---
name: workspace-private-channel-names
description: "Who reads the name of a private channel in a kept sentence (a flow's box, a scheduled action's line): those who may open that channel, a person or an application"
---

## What is the rule?
- A private channel is named to those who may open it. All others read "a private channel" in the same sentence.
- What an application reads names a record only with the scope that reads it, and the kept sentences of a flow's run are read by a person by the same rule: what the person may not see is told by what ran.

## Which function decides?
- `ws_can_read_channel($rights, $channel)` (`access.php`), the one that decides who opens the channel; there is no second rule. It is asked at the moment of reading, so somebody who joins later reads the name and somebody who left does not.

Related: workspace-flows-run-app-names.md, workspace-app-text-names.md
