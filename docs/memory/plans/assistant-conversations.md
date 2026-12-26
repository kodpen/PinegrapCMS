---
name: assistant-conversations
description: Plan (owner 2026-12-26): New conversation starts clean, a person's past conversations with every assistant stand in one list, one is continued, searched or deleted for good; steps ACH1-ACH6
priority: 7
---

## What is asked?
- Owner (2026-12-26, in the architect's window, with a picture of a talk after New conversation): "yeni sohbet dediğimde geçmiş temizlenmeli. geçmiş sohbetler için bir seçenek olup istediğimiz zaman oradan kaldığımız yerden devam edebiliriz. talimat olarak sohbetin kendisini de ilk yanıtında pinegrap ai veya hangi asistansa artık ekler. kullanıcı kalıcı olarak da silebilir".
- It replaces the folded row of `workflow/decisions-made-product-233.md`: the earlier lines are kept, in a list, not above the new conversation.
- His answers the same day (agent channel polls): 560 "Yalnız sohbet silinsin", 561 "Süre olmasın", 562 "Evet, kişi sorunca arasın", 563 "Tek liste, başka asistanla da sürdürülür", 564 "Hayır, kalıcı silme yeter", 565 "Evet, eklensin".
- The ring that read nearly full on a new conversation's first line is bug #21285, a PR of its own.

## What holds for every step?
- A conversation is its person's alone: only they list, open, continue, search or delete it. No administrator, no application's key, no request asked in a channel reads it.
- Every earlier conversation of a talk is a row of `ws_channel_eras` already (`ws_channel_clear()`): no new table. On screen the word is "conversation", never "version".
- A continued conversation is one conversation: its parts are linked, shown in order, told together and deleted together.
- No retention period, no temporary conversation.
- Every assistant a person can talk with: Pinegrap AI, Claude, and a model assistant from the step that gives it a talk.
- A part added to the shared talk (`pg_assistant_talk.js`: the panel's column, the canvas window, the dashboard card) is added to the Studio's Assistant tab (`designer_ai.js`) in the same PR.
- The talk's own actions are classed `message`; the channel's version actions stay refused for a talk.
- How the screens are put together: `plans/assistant-conversations-screen.md`.

## Schema (owner, poll 565)
- One step of the open version, in the baseline too: `ws_channel_eras.continues_id` INT UNSIGNED 0 (the conversation this one continues, of the same person, in any of their talks) with an index, `ws_channel_eras.pinned_at` INT UNSIGNED 0, `ws_channels.era_continues` INT UNSIGNED 0 (what the conversation of now continues). Nothing else.

## Which steps? (claim as `[plan:assistant-conversations] ACH1 — …`)
The plan's holder marks lines `free`; a line without the word waits. What each holds: `plans/assistant-conversations-steps.md`.

- ACH1 (S) `free` The schema step and the readers: a person's conversations over all their talks, a conversation's parts, its name. No screen.
- ACH2 (M) after ACH1: New conversation starts clean; the list, reading one, its name, the pin, the search field, "Save as note".
- ACH3 (M) after ACH2: continuing, with the same assistant and with another; what the assistant is told.
- ACH4 (M) after ACH3: deleting for good; an account's deletion, an erasure and the export.
- ACH5 (M) after ACH3, beside ACH4: the assistant looks in the person's past conversations when asked; no other road reads them.
- ACH6 (S) after all, by the architect: the memory files, a product part with the owner's words, these files deleted.

## What is left out?
- A conversation shared with another person, and a link to one.
- The versions of an ordinary channel: untouched.
