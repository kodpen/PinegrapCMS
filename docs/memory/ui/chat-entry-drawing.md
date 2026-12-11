---
name: chat-entry-drawing
description: Drawing (2026-11-29) of the panel chat opened from a main menu row in the Workspace's frame with no floating launcher; the owner's words, where talks are stored (poll 274), what waits
---

## Where is it?
- `ui/chat-entry-drawing/entry.html` (removed once built; in git at `592ad1f18a`): boards S1 to S4 on the look's tokens, `?light` for the light theme; `entry-dark.jpg` and `entry-light.jpg` are the whole sheet (agent channel messages 16016, 16017).
- `ui/chat-entry-drawing/store.html`, `store-dark.jpg`, `store-light.jpg`: the three ways to store the talks, side by side with what each costs later; the picture of poll 274 (message 16022).

## What did the owner say?
- Owner (2026-11-29, message 15991): the chat balloon lies on Save buttons; chat goes on in the Workspace's style, with direct messages as in Slack, also with agents and assistants, and a talk carried into a channel.
- Owner (2026-11-29, the architect's window), on a first drawing with a top bar button: "şöyle yapalım, sohbet her türlü çalışma alanı çerçevesinde açılsın, çalışma alanı çizilmesin onun yerine öneri olarak çalışma alanını açarak daha fazla özelliğe erişebilirsiniz dese? kanal ve araçlar listede olmaz ama kanalı açmayı teşvik eder, üst menü dar kalıyor ozellikle mobilde yetersiz. onun yerine kanal ikonu yerine sohbet ikonu gelir ve sohbet yazar".
- On this drawing: "bu çizim bence mantıklı geldi ama ileri dönükte düşünmek gerekiyor".

## What do the boards show?
- S1, today: an edit screen whose save bar's Save lies under the launcher (`#pg-chat-root`, 58 px, 24 px from the window's bottom right).
- S2, the Workspace off: the main menu's row is "Chat", with the chat icon and the unread count. It opens the Workspace's frame with talks only: search, "Direct messages", "Site visitors"; no channels, no tools. At the list's foot a card says the Workspace gives more (channels, tasks, notes, flows), with "Turn on the Workspace" and a close button.
- S3, the Workspace on: the row is "Workspace" and its count the list's sum; the two groups stand in the list between Channels and the tools; no card.
- S4, a phone with the Workspace off: the row in the menu drawer and a dot on the menu button, the list full screen with the card, the talk full screen.
- No launcher and no chat window over a page in the panel. The visitor's balloon on the site's own pages stays, as do the "Chat" and "Chat on the site" switches.

## What is the architect's in it?
- Architect (2026-11-29): the card's button shows only to a person who may change the Workspace switch; the card is closed per person; a message that comes on another page shows through the menu's count and the bell, since nothing floats.
- The row "Pinegrap AI" under Direct messages is an assistant asked as in a channel, not the chat window's "AI Chat" tab, a search of the help pages for staff (`chat-window-close-delete-ai.md`).

## Where are the talks stored?
- Owner (2026-11-29, poll 274, message 16022): "Ekip Çalışma Alanı'nda, dış konuşma sohbette". Talks with a team member, an agent or an assistant are Workspace messages; a visitor's and a customer's talk stay in the chat tables (`workflow/decisions-made-schema-59.md`).
- Not chosen: all in the chat tables; all in the Workspace.

## What was built?
- Plan chat-direct-messages (CD1 to CD7, closed 2026-12): no launcher; the chat's own page for an account outside the team (`chat-page.md`, #12558, closing #12515); direct messages as kind `direct` (`workspace/direct-messages.md`); boards S2 and S3 as the frame (`workspace/direct-messages-workspace-off.md`, `-screen.md`); "Site visitors" and the phone dot (`workspace/direct-messages-site-visitors.md`).
- Not built: the "Pinegrap AI" row and a talk with an agent or an assistant; the architect's next plan, after a census of the agents' tiers.

Related: docs/memory/ui/chat-page.md, docs/memory/workspace/workspace-module-decisions.md, docs/memory/workflow/architect-weighs-owner-proposal.md
