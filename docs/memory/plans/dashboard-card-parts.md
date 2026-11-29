---
name: dashboard-card-parts
description: Plan (owner 2026-11-29): a new dashboard card holds parts switched in its settings; the old dashboard's missing parts come back as parts (users, stock, more); DP1 to DP5
priority: 6
---

## What is asked?
- Owner (2026-11-29, message 15991): "eski panodaki bazı özellikler yeni panoya geçmemiş mesela stokta tükenen ürünler gibi. yeni panoyu özelleştirme seçeneklerini genişletelim."
- The same message: "welcome da çevrimiçi etkileşim widgetinda çevrim için olmayan kullanıcılar en son çevrim içi olma zamanlarıyla 5-6 tane ile sınırlı olarak gösterebiliriz."
- What the comparison found: every old widget has a card; what is missing are parts inside cards (`ui/dashboard-old-new-parts.md`). No decision left them out.
- So a card may hold named parts, each switched in the card's settings, and the missing parts come back as parts. Drawn: `ui/dashboard-card-parts-drawing.md`, boards P1 to P3. Each step's detail: `dashboard-card-parts-steps.md` and `-steps-2.md` (DP1), `-steps-3.md` (DP2 to DP5). Where a board and those words differ the drawing wins; what neither says is asked of the architect.

## Which rule holds after it?
- A part is a named piece of one card with its own data: on or off for each person, in the card's settings under "Parts". A card with no part shows no "Parts" group.
- A part off costs nothing: its rows are not read and nothing of it is sent.
- A part that brings back what the old dashboard showed by default is on from the start (Users, Stock); one that widens a card is off (Needs optimizing, Top pages, Overloaded).
- A layout stores only the parts a person changed; a part never touched follows the card's default, so a default changed later reaches everyone who did not choose.
- A role's shared dashboard carries its parts as it carries widths (`ui/dashboard-v2-share.md`).

## What must it never do?
- Change the schema: the parts live in the JSON of `dashboard_layout.layout`, no column and no index is added. `user.user_online_timestamp` has no index; an index is a schema question for the owner and is asked only if the Users read is reported slow.
- Scan the `user` table on every refresh: the Users rows are read at most once a minute for a person.
- Show a person above the reader's rank: the old widget's rule stays (`user_role >=` the reader's role).
- Add a control to the card's face: a part is switched only in the settings, so the cards keep their drawn look (`ui/dashboard-v2-drawn-look.md`, owner 2026-11-12: the dashboard keeps its own look).
- Touch the old dashboard: its widgets stay as they are (`ui/dashboard-v2-overview.md`).

## Which steps? (tests red first; each waits for the one before it)
- DP1 (M) the parts mechanism (registry, layout, request, the "Parts" group) and the Users part of Online Engagement. Opened on a sandbox.
- DP2 (S) after DP1: the Stock part of Ecommerce Summary. Opened on a sandbox.
- DP3 (M) after DP2: Needs optimizing on File Management and Top pages on Google Analytics, both off at first. Opened on a sandbox.
- DP4 (S) after DP3: Overloaded on Team Pulse (off at first) and the Firewall card's "Turn on the firewall" link while the firewall is off. Opened on a sandbox.
- DP5 (S) close-out after DP4: the lasting facts to `ui/`; this file and its three steps files deleted.
- One worker at a time: every step changes the dashboard screen and `pg_dash_edit.js`, so a step waits for the landing of the one before it.

## What is not covered?
- "Waiting for a reply" chats of the old widget: the chat's own count shows them; where the chat opens from is the chat plan's (poll 274, `ui/chat-entry-drawing.md`).
- A twelve-month period on the Visitors card: every card's period is one of three (`pg_dashboard_v2_periods()`); the visitor report holds the long view.
- Rows of products running low: the Operations Desk card counts them.
- Parts on the greeting card: it has its own switches.

Related: docs/memory/ui/dashboard-card-parts-drawing.md, docs/memory/ui/dashboard-old-new-parts.md, docs/memory/ui/dashboard-v2-edit-mode.md
