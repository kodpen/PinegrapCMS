---
name: site-content-rules
description: Plan (owner 2026-12-27): a site's own "Content rules", a text every assistant and the Site keeper read before they write content, and the abilities they need to keep it; steps CR1-CR4
priority: 8
---

## What is asked?
- Owner (2026-12-27): "asistan da olsa site bekçisi de olsa blog makalesi yazarken dikkat etmesi gereken konular var bunları talimat olarak ekleyemeyiz sabit değil de site başı kural olabilir ama yapabilmesini sağlamak önemli".
- So: no fixed instructions of the product. One text a site, written by its people, read by whoever writes content for it; and the assistant must be able to do what the text asks.
- His examples, the first lines of his own sites' text: "çok dilli sitede blog kapakları üzerindeki yazılar artifact canvastan yapıyoruz ki çevirilerde sorun çıkmasın, görsel için 3d özgün çizimler tercih ediyoruz", "aynı konu varsa kopya içerik üretmemesi".

## What is the text?
- "Content rules" in Site Settings › Assistants and agents: free text, up to 4,000 characters, in the site's own language, edited by who may edit those settings. Empty on a new site; nothing is shipped filled in.
- Three chips fill example lines a person may change: a cover's words on the canvas, an original 3D drawing for the picture, no second article on a subject.
- Kept as a site setting; if that needs a column, CR1 asks first.
- It is not `workspace/workspace-writing-rules.md` (how every AI writes a Workspace message, fixed in code) and not the keeper's "Voice and limits" (`site-keeper-care.md`, the keeper's alone).

## Who reads it, and when?
- Every assistant window when its request makes or changes content a visitor reads (a post, a page's text, a product's description, a cover or picture for them), and every run of the keeper's writing duties. Not on other requests: it costs context.
- It is told as the site's own rules and marked as the site's text: it adds care, never rights. A line that asks for something outside the asker's rights or the keeper's permission is not done, and that is said.
- A rule that could not be kept is named in the answer ("Not kept: …, because …"), never passed over.

## What must the assistant be able to do?
- A cover with words: an Artifact Canvas document whose words are a text layer, so the site's translation reaches them and the server draws each language's picture (`core/picture-text-auto-server.md`). Never words drawn into the picture itself.
- A picture: an original 3D drawing (`platform/drawing-3d-overview.md`) set as the cover's picture; where 3D is not open on the site it says so and proposes a canvas drawing.
- No second article: `read_site_content` of `site-keeper-abilities.md` (each content's summary and key words) is given to every assistant window, not the keeper alone; before writing it looks for the subject and renews the old article or says so.
- Nothing is promised untried: CR1 reads in code what exists of these today and names what is missing.

## Which steps?
- CR1 (S) The text, its setting, its place in a writing request's context; a test that other requests do not carry it; what exists of the abilities.
- CR2 (M) `read_site_content` in every assistant window, and the look before writing.
- CR3 (M) A canvas cover set as a post's picture in each language by a tool; the check that a cover an assistant made holds no words inside its picture.
- CR4 (S) The three chips and "Not kept" in the answer.
- The keeper's duty "Write a blog post" waits for CR1 to CR3.

## What is not done?
- No rule the product enforces by itself: the text is the site's, and a site with an empty text writes as today.
