---
name: picture-text-animation
description: Plan (owner 2026-12-09): a saved Artifact Canvas animation or video gets a language's copy as a still does; the rules, the panel steps PA1 to PA6, the server steps PS1 to PS6
---

## What is asked?
- Owner (2026-12-09, `workflow/decisions-made-product-195.md`): the words of a saved animation or video (GIF, APNG, WebP, MP4, WebM) are translated with the site, and a page in another language shows that language's copy. One plan for the five formats.
- Today (`core/picture-text-overview.md`): the `animation` action writes nothing into the store; words are read only from `doc.layers`, never a closed scene; the animation's document keeps only `{source, base, format}`; frames and encoding are the browser's; the page pass reads no `video`.

## Which rules bind every step?
- What binds a still binds an animation: only a picture a page has shown is counted, sent and made; made only once every counted text is translated; the source shown until then; no right-to-left language; the copy is a `files` row in the source's folder, found only through `file_translation`.
- Only words a visitor sees are counted (owner, on cost): of the scenes the animation plays, on visible layers, on the artboard at rest or at one of the layer's keys. One word in two scenes is one string.
- A language's copy is the source's own save made again: same format, size, rate, repeat and sound, the words changed and fitted. Never a still in an animation's place.
- No schema change is expected: `file_translation` is keyed by the file's id and an animation is a file. A step that finds it needs a column stops and asks.
- Own code in the browser and on the server, as the animation's (`ui/image-editor-animation.md`); the one outside engine is the host's ffmpeg, for MP4 and WebM on the server only (owner).
- Left out (owner): an animated SVG's words, subtitles. Words and speech inside a video clip are pixels and sound: never translated.

## Which steps?
- Owner (2026-12-09): steps that do not clash run at the same time; a step starts once the steps it builds on have landed.
- From the start: PA1, PA5, PS1, PS3. PA1 and PA5 change different functions of `includes/fn/picture_translation.php`.
- Then: PA2 after PA1, PA3 after PA2, PA4 after PA3, PA6 after PA4 and PA5; PS2 after PS1, PS3 and PA3, PS4 after PS2, PS5 after PS4, PS6 last.
- PA1 the store's rules, PA2 a language's document over scenes: `picture-text-animation-steps-store.md`.
- PA3 the copy made in the Artifact Canvas, PA4 the queue and the open panel: `picture-text-animation-steps-copy.md`.
- PA5 the page, PA6 the Translations screen, the doors and the close-out: `picture-text-animation-steps-page.md`.
- Screens in words: `picture-text-animation-screens.md`.
- Claim as `[plan:picture-text-animation] PA<n> — <topic>` (`PS<n>` for the server's).

## What about the server?
- Owner: the server makes the copies too. Today it draws only a still of plain text and shapes (`core/picture-text-auto-server.md`) and has no frame, encoder or decoder.
- Owner (2026-12-09, "ikisi birlikte"): GIF, APNG and WebP by own code on every host; MP4 and WebM by the host's ffmpeg where it is installed, else by an open panel. ffmpeg is called, never shipped or fetched.
- PS1 the motion's twin, PS2 frames and the job, PS3 own encoders, PS4 the host's ffmpeg, PS5 video clips, PS6 close-out: `picture-text-animation-steps-server.md`.
- Until they land an open panel makes every copy and the server's job leaves an animation's row alone.

## What is not this plan's?
- pinegrap.com's flat screenshots (owner: they stay in English).
- A Workspace canvas, a member's or an agent's: its saves keep no texts.
