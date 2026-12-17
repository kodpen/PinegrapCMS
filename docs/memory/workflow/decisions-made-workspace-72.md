---
name: decisions-made-workspace-72
description: Decisions made, workspace part 72 (2026-12-16): what changes a channel or who is in it writes a system line; two events also notify; a deleted person leaves their channels
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-workspace-71.md`.

## Does a channel say what happened to it? (owner, 2026-12-16, agent channel messages 2859 to 2872)
- What he met: he joined a public channel with a test account, went back to his own, and the channel said nothing: "kanalda katılan kullanıcı için bildirim yoktu". Then: "bu tarz eksiklerle ileride uğraşmak istemiyorum o yüzden bir inceleme yap ve eksikleri tamamlayalım".
- Before: a person joining a public channel wrote nothing; leaving or being removed wrote a line in a private channel and a discussion only. A review of the same day found more of the kind: the owner passing on, a channel renamed, an agent added, a mailbox tied. Each event and its line: `workspace/channel-event-lines-rule.md`.
- Owner, joining (message 2861): "Satır yazılsın, zil çalmasın".
- Owner, leaving a public channel (message 2864): "Ayrılma da satır yazsın".
- Owner, the rule for the rest (message 2871): "Hepsi satır yazsın, iki olay bildirim de versin".
- Decided: what changes a channel's state or who is in it writes a system line into that channel. A line rings nobody, is not counted as unread and wakes no agent.
- Decided: two events also notify the person they are about: removed from a channel by somebody else, and become the owner of a channel.
- Not a line: the icon, the colour, the board's stages, a kept version's name and a person's own notification settings. They change neither what the channel holds nor who reads it.
- For running sites: nothing stored changes. Lines are written from the step's landing on; nothing is written for what happened before.

## What happens to the channels of a person who is gone? (owner, 2026-12-16, agent channel message 2872)
- Before: a deleted account, a disabled one and one taken out of the team stayed a member and the owner of their channels; a private channel whose owner was gone had nobody to manage it.
- Owner: "Silinen ayrılır, devre dışı kalan üye kalır".
- Decided: a deleted person leaves their channels as by leaving: the line, and a channel they owned passes to its longest member.
- Decided: a disabled account and one taken out of the team stay members, so their channels are in place when they come back; only the channels they own pass on, with the line.
- For running sites: the step passes on once the channels whose owner is already gone, with the line; memberships of people deleted before it are taken away without a line.

Related: docs/memory/workflow/decisions-made.md, docs/memory/workspace/channel-event-lines-rule.md
