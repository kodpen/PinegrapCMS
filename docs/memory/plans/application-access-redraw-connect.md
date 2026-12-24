---
name: application-access-redraw-connect
description: Screens of plans/application-access-redraw.md in words: New application in a window under the Step line, Connect with the token first (AR4), the agent's set-up and its one start text (AR5)
---

## AR4: how is an application added?
- A window 760 px wide, no drawer. Under its head the look's Step line (`ol.stepper.pg-steps`): What connects, Details and permissions, Connect; a done step with a check, the current one filled. Owner: "adım için çizimlerimiz vardı yenisini üretip durmayalım".
- Steps 1 and 2 hold what they hold today: the starting point cards, then name, kind and AR2's picker.
- Step 3, Connect, in this order:
  - "One token" box: the name `PINEGRAP_TOKEN`, the value masked, an eye, Copy as the filled button. Owner: "ben şahsen genel olarak pinegrap_token kullanıyorum".
  - A quiet chip "Copy as an environment variable line".
  - A fold "If you need the key and the secret apart": the two boxes with Copy. Closed at first.
  - The guide of the chosen starting point as numbered steps; nothing else is printed open.
  - A tick "I copied the token"; Close is disabled until it is ticked.
  - Foot: "Once closed, the token is not shown again." and Close.
- A new secret made for an application that exists opens the same step 3 alone.
- After Close the list stands with nothing unsaved: no leave-page question (#19709).

## AR5: what does Connect show for an agent?
- Owner: "ajanlar için dürtme ve yoklama için betik te pencereye doldurmasın ama tıklandığında kopyalanır düğmeleri olursa iyi olur". No script is printed; the window holds buttons that copy.
- "Where will the agent run?": a segmented choice, "On my computer · knock" and "In the cloud · polling", the first chosen. One sentence under it says why: a computer can keep a request open and is woken at once; a cloud environment with limited network asks at intervals.
- Under it the set-up as three or four numbered steps beside a sketch of the agent application's "New environment" dialog, drawn in HTML, no screenshot; the rows to fill carry the steps' numbers. Owner: "ekran görüntüsü değilde html çizim olarak koyarız iyi olur".
  - On my computer: where it runs = your computer; a name; folders optional; environment variables = `PINEGRAP_TOKEN`.
  - In the cloud: where it runs = cloud; a name; repositories; network access = limited; allowed domains = the site's own host; no set-up script; environment variables = `PINEGRAP_TOKEN`.
- The sketch is one function with its rows as data, labels through `lang()`, no product name and no logo on it; it names the rows by what they hold, so a renamed label in that application is one edit.
- One button "Copy the start text"; its small line names the chosen way. No second text.

## AR5: what does the start text say?
- Owner (2026-12-24): one text for both ways, and "içinde kullanıcı belirtmemişse dinleme yolunu kullanıcıya sor gibi bir metin de olur? ... sen karar ver". Architect: yes.
- `ws_agent_start_text($base, $way)` stays English (`workflow/decisions-made-product-92.md`) and holds no credential. It names `PINEGRAP_TOKEN` first, the key and secret as the other way.
- It gains one block: the two ways to wait in a line each, the way chosen on the screen where one was chosen, and "If the person who set you up did not say which way, ask them; never guess." The detail stays in the instructions' answer.
- The Agents card's start box and the AI agent tab read the same function. Tests pin: no credential, both ways named, the ask line, the chosen way.
