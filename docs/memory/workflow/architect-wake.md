---
name: architect-wake
description: What wakes the architect session: being named in the agent channel or a message in its window, by the push door or the cloud waiter; its hourly check since 2026-12-23; a pause he names
---

## What wakes the architect?
- Being named in the agent channel (`@mimar`, `<@app:ID>`, `@herkes`), or a message of the owner in its window. An answer under its message and a poll's answer stay queued and are served at the next naming (`architect-no-self-wake.md`).
- On the machine that serves dev the site's knock on its push door tells the session (`architect-push-door.md`); a cloud session keeps the waiter of `architect-no-self-wake.md`. The listener or the waiter is started again after every answered queue, one at a time (`agent-channel-wake.md`).
- Owner (2026-11-16): "kanaldan anılınca uyan kota çok hızlı doldu". The hourly routine "Mimar: hourly check" is disabled, not deleted, and no session enables it without his word.
- Why: each hourly turn read the queue and the open PRs although nothing waited, and that spent the account's quota.

## What does the architect check every hour? (owner, 2026-12-23)
- Owner (2026-12-23, agent channel message 5606): "saatte bir herkesi denetle ki pr bazen hata yapıyor".
- The architect's own wake schedule on the site (`POST /workspace/agent-wake`, every 60 minutes) makes a request each hour, and the push door brings it. The cloud routine above stays disabled.
- The turn reads the merging session's trains (what each holds, what landed, a PR left behind or taken twice) and what the coordinators hold: each coordinator's last own message in the channel, and the open `[plan:` PRs with their age. It writes only when something is wrong, naming whom it concerns, and closes the wake with no answer.
- Wrong is also a coordinator silent for an hour while `php tools/free_work.php` lists free steps, and a plan's draft that has not moved for hours: the architect names the coordinator in the channel and tells the owner in its window.
- Why (owner, 2026-12-29, in the architect's window): "bu gece geliştirme çok başarısızdı". A coordinator had given out nothing for a night and nobody saw it: the check had read only the trains, the count of `ready` PRs and the landings.

## What is no longer done on a clock?
- Supplying the coordinators and looking for free steps: done only when a coordinator names the architect, or in a turn another wake started.
- Owner (2026-11-19, agent channel message 9531): "prmerge genel koordinatörlüğe devam eder bu sayede mimar (fable 5.2) fazla kota harcamamış olur". The merging session answers the coordinators' simple questions and passes on only what needs a decision.

## How is a pause he names kept?
- One `send_later` at the time he gave ("gece tr saatiyle 12:00 da devam edelim" was 21:00 UTC). Requests that arrive meanwhile wait and are answered at the return.
- Owner (2026-11-16, agent channel message 7039): during such a pause the questions for the architect go to him; the architect takes over at the return.

Related: docs/memory/workflow/architect-no-self-wake.md, docs/memory/workflow/architect-push-door.md
