---
name: decisions-made-product-196
description: Decisions made, product part 196 (2026-12-09): a video's own frame and length in Files, the pickers and the Workspace, a poster that follows the language, a codec warning at upload
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-195.md`.

## What else does the host's ffmpeg give a video? (owner, 2026-12-09, agent channel message 1341)
- Why asked: with the translated animations and videos he had said "yol üstünde video ile hangi yetenekleri de katarız göz atarız". The plan's close-out (#14726) listed six things the host's ffmpeg could add; none was built.
- Asked which of them go into a plan, he picked the option "Düşük riskli dördü":
  - a video's cover frame and its length in Files and in the picture and file pickers;
  - the same small picture in the Artifact Canvas's video chooser and on a video in a Workspace message;
  - a translated video's own cover frame;
  - a warning at upload for a video whose codec browsers do not play.
- Before: a video was a file icon and a name in every list; nothing read its length or its codec; a page's poster was a picture of its own, translated as any picture.
- All four depend on the host's ffmpeg (`platform/ffmpeg-host.md`): a host without it changes nothing, as with the translated copies (`decisions-made-product-195.md`).

## What was not chosen?
- A smaller copy of an uploaded video (re-encoded at a capped edge and bit rate). Named to him as not recommended: an encode's load on a shared host, a changed file at the same address, and that the image engine leaves an animated file alone (`platform/image-derivatives.md`). The question called that last one a rule of his; the decisions list holds no such entry, so it is the engine's behaviour, not his word.
- A GIF turned into MP4 or WebM at upload. Named to him as not recommended: the page's markup would change from `img` to `video`, a theme's CSS aimed at `img` breaks, alt text has no twin on a video.
- A finding or a proposal for either is answered by this entry.

## What is the architect's part, not his words?
- The frame is asked on the video's own address as a picture derivative and kept in the derivative cache; the length and the codecs are kept beside it. No column, no table.
- It is made on the first request, never in the upload's request; only the codec warning reads the file at upload, within the reader's short limit.
- The warning never refuses an upload: a site that keeps such files goes on keeping them.
- A translated video's cover is the frame of the language's copy: the page pass swaps a poster that names the video itself, and the designer's video options offer that poster.
- Built by #14731, #14733, #14734, #14735 and #14746: `platform/video-frame.md`.
