---
name: decisions-made-product-412
description: Decisions made, product part 412 (2026-12-27): the AI Chat is removed from the panel and the Workspace; the release does not wait for iyzico on a booking's deposit and a form's fee
---

## Where are the rules and the other parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-411.md`.

## Does the AI Chat stay? (owner, 2026-12-27, agent channel)
- No. Owner (2026-12-27): "Panelin sohbet sayfasında ve Workspace'te çıkan "AI Chat" kaldırılsın (pinegrap/chat.php, pg_chat_page_config() içindeki ai bölümü). Asistanı olan Pinegrap AI'a ya da kendi asistanına sorar. Kaldıran sürüm sitelere gidince haber verin, Cloudflare'deki karşılığını kapatacağız."
- He wrote it with the report of that day's outage of the service behind it, which was no fault of the CMS.
- The architect's, with it: nothing of it was stored on the server. Its talks were kept in the browser alone, under one key, by browser and not by account; that key is cleared after the update on whichever panel page opens first. The release notes say so, and that what is wanted is copied before the update.
- The service's shared host (script permission only) stays in the built-in content policy for this version; whether it leaves is asked after the release.
- The architect tells the owner in the agent channel when the version that removes it has reached the sites.
- It replaces the words of `decisions-made-workspace-80.md` that put "AI Chat" among the assistants.

## Does the release wait until a booking's deposit and a form's fee can be paid with iyzico? (owner, 2026-12-27, poll 11065)
- Both are new in the open version, and their payment steps never offered iyzico (#22181). No running site loses anything: the last released version has neither.
- He chose "Beklemesin; yetişirse bu sürüme": the mend is written and tried on the trial site by a person paying with a test card; ready by the launch it goes into this version, else into the first patch. Until then the deposit and the fee are paid by the ways the step offers today.
- Not chosen: "Beklesin" (no release before a deposit is paid with iyzico and tried).
- The architect's design, with it: the step has its own list of ways. Picking a way that needs them asks for the missing billing fields alone (name, surname, address, city, country), filled only from the signed-in customer's own record, never by a typed e-mail address; a retry asks only what is still missing.
- They are checked as the checkout checks them and written to the deposit's order as its billing address, nothing on the booking's row. A form's fee the same. PayTR is a small PR of its own after it.
