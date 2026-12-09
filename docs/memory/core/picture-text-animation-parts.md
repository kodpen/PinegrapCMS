---
name: picture-text-animation-parts
description: A translated animation or video (owner 2026-12-09, #14677 to #14726): which file holds each part, the panel's and the server's, and which PR each step id PA1 to PA6 and PS1 to PS6 names
module: picture_translation, picture_server_frames
---

## Which file holds each part?
- The store's rules `picture-text-animation-store.md`, the language's document over scenes `picture-text-animation-language.md`, the copy in the Artifact Canvas `picture-text-animation-copy.md`, the queue and the open panel `picture-text-animation-queue.md`, the page's videos and posters `picture-text-translation-page-video.md`.
- The server's job `picture-text-animation-server.md`, its motion twin `picture-motion-twin.md`, frames `platform/image-server-draw-frames.md`, own encoders `ui/image-editor-encode-server.md`, videos `picture-text-animation-video.md`, clips `picture-text-animation-clips.md`, the host's ffmpeg `platform/ffmpeg-host.md`, what this host makes `picture-text-server-makes.md`.
- Where an outside engine is allowed: `ui/image-editor-animation.md`. The decision: `workflow/decisions-made-product-195.md`.

## Which PR is each step id?
- Panel: PA1 #14677 (store), PA2 #14693 (scenes), PA3 #14699 (copy), PA4 #14709 (queue), PA5 #14681 (page), PA6 #14717 (Translations screen, doors).
- Server: PS1 #14678 (motion twin), PS2 #14711 (frames, job), PS3 #14679 (encoders), PS4 #14715 (ffmpeg), PS5 #14719 (clips), PS6 #14726 (System Status, the note, close-out).

## What was never verified?
- A whole row through `pg_picture_tr_frames_row()` with a database (file rows, stamp, keep) on a host with Imagick: its parts are tested apart (#14711, #14715, #14719).
- A server's frames against a browser's export of the same document, pixel by pixel: layers are painted at the artboard's size and scaled down, wipes on whole pixels; the twins' numbers match on shared fixtures.
- Hosts with ffmpeg outside PATH and the usual folders, Windows hosts, PHP 7.1 to 7.3 (ffmpeg never started there): they answer no ffmpeg, so the row waits for a panel.
