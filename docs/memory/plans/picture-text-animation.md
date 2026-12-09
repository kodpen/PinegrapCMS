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
- PA1 (M) The store's rules.
- PA2 (M) After PA1: a language's document over scenes.
- PA3 (L) After PA2: the copy made in the Artifact Canvas.
- PA4 (M) After PA3: the queue and the open panel.
- PA5 (M) The page. Shares `includes/fn/picture_translation.php` with PA1, in other functions.
- PA6 (M) After PA4 and PA5: the Translations screen, the doors, the panel's close-out.
- PS1 (L) The motion's twin.
- PS2 (L) After PS1, PS3 and PA3: frames and the job.
- PS3 (M) Own encoders.
- PS4 (M) After PS2: the host's ffmpeg.
- PS5 (L) After PS4: video clips.
- PS6 (S) After PS5: close-out.
- Their texts: the panel's steps PA1 to PA6 have landed (#14677 to #14717), their lasting rules in `core/picture-text-overview.md`; the server's in `picture-text-animation-steps-server.md`.
- Claim as `[plan:picture-text-animation] PA<n> — <topic>` (`PS<n>` for the server's).

## What about the server?
- Owner: the server makes the copies too. Today it draws only a still of plain text and shapes (`core/picture-text-auto-server.md`) and has no frame, encoder or decoder.
- Owner (2026-12-09, "ikisi birlikte"): GIF, APNG and WebP by own code on every host; MP4 and WebM by the host's ffmpeg where it is installed, else by an open panel. ffmpeg is called, never shipped or fetched.
- Until they land an open panel makes every copy and the server's job leaves an animation's row alone.

## What is not this plan's?
- pinegrap.com's flat screenshots (owner: they stay in English).
- A Workspace canvas, a member's or an agent's: its saves keep no texts.
