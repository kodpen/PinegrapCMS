---
name: decisions-made-product-396
description: Decisions made, product part 396 (2026-12-26, owner): the assistant's past conversations, order commands as one card, a line written while it works, looking back, drafts, web search
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-395.md`.

## What becomes of an assistant's earlier conversations? (owner, 2026-12-26, to the architect; polls 560 to 564)
- His words: "yeni sohbet dediğimde geçmiş temizlenmeli. geçmiş sohbetler için bir seçenek olup istediğimiz zaman oradan kaldığımız yerden devam edebiliriz … kullanıcı kalıcı olarak da silebilir". It replaces the fold of `decisions-made-product-233.md`: a new conversation starts with nothing of the one before.
- Poll 560, what a delete takes: "Yalnız sohbet silinsin". Files and artifacts it made stay where they are; the delete window says so.
- Poll 561, a period after which conversations go by themselves: "Süre olmasın". Only the person deletes. Not chosen: a period the site sets, which the architect had recommended.
- Poll 562, may the assistant search earlier conversations: "Evet, kişi sorunca arasın". The person's own only, only when the question calls for it, naming the conversation; a switch in the person's assistant settings. A deleted one is never searched.
- Poll 563: "Tek liste, başka asistanla da sürdürülür". One list with each assistant's mark; going on with another assistant says first that the conversation goes to that assistant's provider.
- Poll 564, a temporary conversation that is never kept: "Hayır, kalıcı silme yeter". Not chosen: the temporary kind, which the architect had recommended.
- Built by `plans/assistant-conversations.md`; its columns: `decisions-made-schema-126.md`.

## What does the assistant do with a command of several steps on one record? (owner, 2026-12-26; poll 566)
- His words: "gelen xxx siparişi ya da son siparişin 'faturasını kes, irsaliyesini kes, iptal et' gibi komutlar verildiğinde tüm işlemleri bizim için hazırlasın ve onay sorsun. onayladığımızda işlemler tamamlansın ve sohbete fatura yolu, irsaliye yolu ve/veya sipariş yoluyla ilgili dosyaları verebilsin … başka site özelliklerinde de kurgulansın".
- Poll 566, which money actions: "İade, kredi ve ödendi işareti girsin; silme girmesin". A refund, store credit and "Mark as paid" may be steps, always asked; deleting an order is never one.
- Architect: such a card always asks, whatever leave was given; PDFs go into a channel only by a tick on the card, as everybody there could open them. Rules and files: `workspace/assistant-chains-rules.md`.

## What happens to a line written while the assistant works? (owner, 2026-12-26)
- His words: "sohbeti sürdürdün ancak sürdürmene engelleyecek şeyi de sıraya aldın. pinegrap asistanı içinde aynısını yapmak isterim". It opens no second request: the run reads it at its next step. `plans/assistant-message-while-working.md`.

## Does an assistant look at what it made, read drafts, search the web? (owner, 2026-12-26; poll 569)
- "gözlemleyip eksik bıraktığı taraf için düzeltmeleri hemen o turda yapabilse iyi olur … belli bir sınır çerçevesinde (loop istemeyiz)"; "taslak olan, o kullanıcının yetkisi dahilindeki içeriğe de erişmeli"; "sandbox yerine web araması ve doğrulaması gelebilir".
- Poll 569, where Pinegrap AI's search comes from: "Pinegrap platformu üzerinden". Not chosen: a search provider's key the site owner enters.
- Architect: two rounds of look and mend a request; nothing starts by itself after an answer. `plans/assistant-looks-back.md`.

Related: docs/memory/workflow/decisions-made-product-233.md
