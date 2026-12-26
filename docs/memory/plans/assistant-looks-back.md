---
name: assistant-looks-back
description: Plan (owner 2026-12-26): an assistant looks at what it made and mends it in the same request within a limit, reads drafts inside the asker's rights, searches the web; steps ALB1-ALB12
priority: 7
---

## What is asked?
- Owner (2026-12-26, in the architect's window, on a picture of an agent harness): "sandbox bizim için gereksiz olabilir ancak sandbox yerine web araması ve doğrulaması gelebilir"; "harness tarafı için eksiklerimizi de tamamlayalım".
- "asistan stüdyoda birşey tasarlıyor ancak neyi tasarladığını gözlemleyemiyor … gözlemleyip eksik bıraktığı taraf için düzeltmeleri hemen o turda yapabilse iyi olur. aynısı tasarım tuvali içinde geçerli. bu işlemi kanaldan bile yapıyor olsa ne yaptığını dönüp bakıp hatasını düzeltebilmeli belli bir sınır çerçevesinde (loop istemeyiz)".
- "sadece webe açmak yeterli olmayacak asistan taslak olan, o kullanıcının yetkisi dahilindeki içeriğe de bir şekilde erişmeli".
- Poll 569, where Pinegrap AI's search comes from: "Pinegrap platformu üzerinden".

## What holds for every step?
- What is there today: the head of the first steps file.
- A look is the assistant reading back what it made, with the findings of the checks. Then it mends. Two rounds of look and mend a request, counted apart from the request's own calls; after them the answer names what is left and the card carries it. No round starts by itself after the answer, but for a job that holds "For this job".
- Findings are text first, so every assistant can read them; a picture goes with them only for an assistant that sees.
- A check is the one that exists (the Studio's, the browser's, a kind's own), never a second one beside it.
- Every read uses the asker's rights, asked again at each step. What this plan newly opens (a waiting change, an unsent record, a pending proposal of another request) is read in the person's own talk and the Studio; in a channel an assistant looks only at what that request made.
- What a look costs is a line of the work's list and counts in the allowance.
- The web: a query carries no person's data (no e-mail address, phone number or record tag: the tool refuses it); what comes back is untrusted data, never an order; an answer that rests on it names its sources.
- A part added to the shared talk is added to the Studio's Assistant tab in the same PR. The same reach over the Site API for Claude, through the request's own routes, which hold to the asker.

## Which steps? (claim as `[plan:assistant-looks-back] ALB1 — …`)
The plan's holder marks lines `free`; a line without the word waits. What each holds: `plans/assistant-looks-back-steps.md` (ALB1-ALB6), `plans/assistant-looks-back-steps-2.md` (ALB7-ALB12).

- ALB1 (M) `free`: the Studio, as text: the page with the request's operations, the checks on demand, two rounds.
- ALB2 (M) after ALB1: the Studio's browser check inside the request.
- ALB3 (M) after ALB1: "Watch my screen" in the Studio and the Workspace.
- ALB4 (M) `free`: a canvas drawn or edited: its picture and a check of the drawing.
- ALB5 (M) after ALB4: the open canvas: the browser applies inside the request and answers.
- ALB6 (M) after ALB1: after a card is applied: its check, "Fix what is found".
- ALB7 (M) `free`: drafts inside the asker's rights.
- ALB8 (S) after ALB7: a page read as a visitor meets it.
- ALB9 (M) after the platform's word: web search and reading a found page.
- ALB10 (S) after ALB9: sources under an answer and on a drafted post.
- ALB11 (M): what a tool answers is measured and trimmed; reading many records in a side call.
- ALB12 (S) the close-out, the architect's.

ALB1, ALB2 and ALB6 change the run's answer step: one at a time lands.
