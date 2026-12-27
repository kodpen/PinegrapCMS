---
name: decisions-made-workspace-77
description: Decisions made, workspace part 77 (2026-12-17): an application agent's answer is refused while its request's files are unread (409 files_unread); the passing second answer was replaced 2026-12-27
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-workspace-76.md`.

## What does the site do when an agent answers without reading the request's file? (owner, 2026-12-17, poll of agent channel message 3084)
- Before: nothing. An application agent answered a request whose message carried a PDF without fetching it; the queue, the brief and the file route all held the file. The brief named it as a remark and the instructions did not mention files.
- Owner, to the architect: "ileride aynı tuzağa daha düşük modeller daha kolay düşecektir o yğzden geliştirme yapmak gerek."
- Two parts. Issue #15838: the brief orders the read, a voice request comes as words, the context lists files. Then the guard, asked as a poll. Offered: refuse the first answer; let it pass and mark it in the channel; no guard. Owner: "İlk yanıtı geri çevirsin".
- So: on the answer route, while this key fetched none of the request's files since the claim, the first answer is refused with 409 `files_unread`, naming each file and the route to read it. A fetch of a file lifts it. The second answer passes whatever was read: an agent that cannot read a file says so in its answer.
- `no_answer` is held to the same: an emoji without opening the file is the same miss. A request without files, a voice message and the `fail` route are untouched.
- For running agents: a client that answers a file-carrying request unread sees one 409 and passes on its second call; the chosen option said so ("Bugün çalışan ajanlar dosyalı bir istekte bir kez 409 görür").
- Owner (2026-12-27): replaced in part by `decisions-made-product-409.md`: every answer is refused until a file was fetched or the answer says with `files_unread` why not. The second answer still passes in the code until that change lands.
- No schema: the marks live in `ws_ai_requests.ai_state`. Built by issue #15863, after #15838's PR.

Related: docs/memory/workflow/decisions-made.md
