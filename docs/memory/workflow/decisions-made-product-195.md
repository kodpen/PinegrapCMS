---
name: decisions-made-product-195
description: Decisions made, product part 195 (2026-12-09): a saved animation or video gets a language's copy, the server makes it too (own code, the host's ffmpeg for video); pinegrap.com's pictures stay
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-194.md`.

## Are a saved animation's and a video's words translated? (owner, 2026-12-09, agent channel messages 1277, 1285, 1286)
- Before: picture text translation left saved animations and videos out (`core/picture-text-overview.md`).
- Why asked: Owner: "bir ajan pinegrap.com sitesi düzenlemerinde hareketli görseller kullandı ve bu görseller maalesef çeviri sistemi dışında kaldı ve ileride revizyon gerektirecek".
- Decided: an animation or a video saved from the Artifact Canvas (GIF, APNG, WebP, MP4, WebM, in one plan) gets a language's copy as a still does, and a page in another language shows it.
- The server too. Asked whether a language's copy is made only by an open panel, Owner: "video motoru bizim için sorun değil geliştirelim. yani genişletilmiş olarak başlarız yol üstünde video ile hangi yetenekleri de katarız göz atarız."
- Which engine, asked with three options (agent channel message 1287): Owner (message 1290): "ikisi birlikte". GIF, APNG and WebP by own code on every host; MP4 and WebM by the host's ffmpeg where it is installed, else by an open panel. ffmpeg is called, never shipped.
- Not chosen: own code alone (no video on the server); ffmpeg alone (nothing on a host without it). This widens "own code, no outside engine" of `ui/image-editor-animation.md` for the server's video only.
- Left out for now: an animated SVG's words and subtitles. Owner: "evet bunlar yakın zamanda ihtiyaç olacak mı bakar gerekirse yaparız".
- Cost. Owner (message 1286), on reading every scene's texts: "bu tasarım sağında solunda dağıtılmış metinler olursa siteye ek çeviri masrafı üretebilir." So only words a visitor sees are counted: of the scenes the animation plays, visible, on the artboard.
- The architect's part: the same holds for a still, where a visible text left wholly off the artboard is counted and sent today; the plan's first step closes it.
- Looks. Owner: "çizimleri seçmeli soru olarak kanaldan sunarsın yanıtlarım": each screen's drawing is asked of him as a question with options in the agent channel.
- Owner: "bir yandan artifact canvas da geliştirilebilir, takip edelim": what the work shows missing in the Artifact Canvas is brought to him.
- For running sites: an animation shows its source until its language's copy is made; a still changes only by an off-artboard text leaving its counts.
- Plan: `plans/picture-text-animation.md`.

## Do pinegrap.com's pictures stay in English? (owner, 2026-12-09, agent channel message 1285)
- Found: the site's moving scenes are HTML whose words are page text and are translated; the pictures inside them are panel screenshots, flat pictures whose letters are pixels, the same file in every language.
- Owner: "pinegrap.com ingilizce görseller kalabilir, ileride görseldeki metinleri otomatik ayıklayan bir sistem getirdiğimizde ele alırız."
- Decided: they stay as they are. They are taken up when Pinegrap reads the words out of a flat picture by itself; that system is not planned yet.

Related: docs/memory/plans/picture-text-animation.md, docs/memory/core/picture-text-overview.md, docs/memory/ui/image-editor-animation.md, docs/memory/workflow/decisions-made-product-64.md, docs/memory/workflow/decisions-made-product-75.md
