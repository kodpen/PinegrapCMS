---
name: decisions-made-product-233
description: Decisions made, product part 233 (2026-12-14): one talk between a person and an assistant, the docked panel, the Studio's memory, New conversation, the Workspace row, a channel's first naming
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-232.md`. The same day's other answers: `decisions-made-product-234.md`.

## Is there one talk with an assistant, or one per screen? (owner, 2026-12-14, agent channel)
- One. His words: "asistan ile direkt mesaj, artifact canvas, asistana sor, design studio ve pano asistan widgeti asistan konuşma alanı seçilen asistan ile geçmişi hatırlayabilir tek sohbet olur."
- A person has one talk with each assistant. The panel's Assistant, the Studio's Assistant tab, the Artifact Canvas, the dashboard's Assistant card and the Workspace show that same talk; a line asked in one place is read in the others.
- It is private: "bir kullanıcının asistan geçmişini diğer bir kullanıcının asistanı göremez, kullanıcı bazlı olur." Nobody else reads a person's talk, and an assistant asked by one person is never told another person's talk.
- Why: the Ask drawer and the dashboard card kept their talk in a channel ("kanala yazılırsa uygun olmuyor. kanal hafızası karışıyor"), and the Studio kept another one for each page.
- Built: `workspace/assistant-talk-overview.md`. Drawn before it was planned (his condition: "her adım iyi planlanır ve cizilirse"): `ui/assistant-talk-drawing.md`.

## Where does the panel show the talk? (owner, 2026-12-14, poll message 2289: "Evet, böyle olsun")
- As a third column at the right of every panel screen, docked like the Workspace's Channel info: the page narrows, nothing lies over it, and it stays open from screen to screen. His words: "ekranın sağına yapışık gelsin. sekme değişse bile açıksa tekrar açılsın".
- Its inside is the Studio's Assistant tab he approved on 2026-12-11 (`decisions-made-product-204.md`), in the panel's look: one structure for both.
- This replaces the drawer `#ask_assistant` of plan `panel-ask-assistant` and its note naming a channel.

## Does the Studio keep a conversation for each page? (owner, 2026-12-14, poll message 2296: "Evet, tek konuşma olsun")
- No. The Assistant tab shows the person's one talk; what was said on another page or screen is folded under a line naming that place.
- This replaces his rule of 2026-12-12, a memory for each page (`designer/assistant-page-conversation.md`), from the step that builds it on. The tab's structure stays as built.

## What does "New conversation" do? (owner, 2026-12-14, poll message 2291: "Bellek sıfırlansın, satırlar kalsın")
- It resets what the assistant remembers. The lines before it stay for the person, folded; nothing is deleted.
- Not chosen: deleting the history with a confirmation.
- Until then the assistant is given the talk: "geçmişi temizle veya compact sınırına ulaşana kadar geçmiş veri ajana sunulur." The person sets the limit in the field, as "/autocompact 300000".

## How does the Workspace show the talk? (owner, 2026-12-14, poll message 2294: "Evet, böyle olsun")
- As a row of a group "Assistants" below the direct messages; its head says only the person reads it.
- An assistant named in a channel is not told the person's talk. On the person's first naming of it in a channel a card only they see asks whether it may remember their history there; asked once a channel, changed later in Channel info.
- His words: "bir kanalda anılan asistan sistemimizin geçmişinden faydalanmaz, bir şartla ilk anmada bir soru sorulur 'asistan hafızasını hatırlasın mı?'".
- The channel's own lines are told as before; another person's talk never, whatever was chosen.
