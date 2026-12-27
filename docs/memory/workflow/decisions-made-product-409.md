---
name: decisions-made-product-409
description: Decisions made, product part 409 (2026-12-27): the Site keeper (one a site, one permission, the site's allowance, its wakes, what it must have); an answer waits for the request's files
---

## Where are the rules and the other parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-408.md`.

## What is the Site keeper?
- Owner (2026-12-27, said to the architect directly): "asıl niyetim asistana ilerde daha büyük sorumluluklar verebilmek… bugün birçok pinegrap sitesi çalışıyor ancak gündelik işlerini üstlenecek bir personel yok". One assistant a site, "Site keeper" ("Site bekçisi"), Pinegrap AI or a connected one, set up once: it sets itself by its duties, wakes for them, follows the site's state, publishes blog posts, follows orders and tells the owner by e-mail when something unusual happens.
- Reason: running sites have nobody for the daily work. Plan: `plans/site-keeper.md`.

## How does the keeper get its rights?
- Owner (2026-12-27): "yapacağı işler verildiği anda hangi izinlere ihtiyacı olacak tespit edip izin almalı ve bundan sonra artık o işi yapmak için izin istememeli çünkü kullanıcı oturumu açık değilken yapacak". The rights are worked out from the duties when they are given and allowed once; no question at a run.

## How many keepers, and whose allowance?
- Owner (2026-12-27): "siteye sadece 1 bekçi atanabilecek, ve atayan kullanıcının değil sitenin toplam haklarından tüketecek". One a site; it spends the site's allowance, never that of the person who set it up.

## Who sets its wakes?
- Owner (2026-12-27): "uyanmalarını eğer tekrar eden şekilde kurmak isterse kullanıcı izniyle ama bir sefer belli bir saatte uyanmak isterse izin almadan yapabilecek". A repeating wake by the person's permission; a single wake at a set time by itself.

## What must it know and reach?
- Owner (2026-12-27): it knows that cleaning its memory matters; writing an article it knows the other articles so that they link to each other; it reaches 3D, the artifact canvas and web search; it may follow security matters; its context must not swell and it must not invent ("bağlam şişmesi de olmamalı, halüsinasyonu da engellemeliyiz").
- Owner (2026-12-27): "hepsi olmalı", of the architect's list: no unattended run before the security test, and again after a model change; text read from outside is never an instruction; a trial week; Pause and "Undo this run"; the keeper's own share of the day; a duty pauses after three failed runs; the site tells when the keeper falls silent; wakes by event.
- The plan is complete, counting next year's leaps, before a step starts.

## What did the owner settle for the keeper's open points?
- Owner (2026-12-27, the architect's proposals as they stood): only an administrator sets it up; when that person loses the role the keeper goes on and the administrators get one mail; its share of the day is 30 % by default; a site may run it on a connected key alone.
- Schema: a duty is a flow marked as the keeper's, one table for the single wakes, the keeper's own row. The licence's answer may stop a faulty model version (it only stops), and a site with a keeper sends it a heartbeat, a count, so that a silent site is told.

## Is an agent's answer refused until the request's files were fetched?
- Owner (2026-12-27, poll under the agent channel's message 10277): "Dosya çekilene kadar geri çevirsin". Every answer to a request whose files this key never fetched is refused; it passes after a fetch, or when the answer says with `files_unread` why it could not read, shown beside the answer. The agent's own poll and message in that request's channel are refused the same way.
- Reason: an agent answered the owner twice without reading his picture, and passed the first refusal by sending the same answer again. Replaces the passing second answer of `decisions-made-workspace-77.md`.
