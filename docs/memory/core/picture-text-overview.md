---
name: picture-text-overview
description: Picture text translation as a whole (owner 2026-11-16, #10028 to #10448; animations and videos #14677 to #14711): what it does, its binding decisions, what it leaves out, where each part is
module: picture_translation
---

## What does it do?
- An Artifact Canvas picture whose words stand as text layers (or a sticker's label) has them translated with the site; a page in another language shows that language's picture in place of the source, drawn by itself once its texts are translated (`picture-text-auto-draw.md`). Alt and title apart (`translation-attribute-texts.md`).
- A saved animation or video (GIF, APNG, WebP, MP4, WebM) gets a language's copy as a still does (owner 2026-12-09, `workflow/decisions-made-product-195.md`; #14677 to #14711), its words those a visitor sees over its scenes.

## Which decisions bind it?
- Owner (2026-11-17, poll 143, `workflow/decisions-made-product-75.md`): drawn by itself, by an open panel or, with nobody there, by the server.
- Owner (2026-11-16, `workflow/decisions-made-product-64.md`, columns `decisions-made-schema-25.md`): the source shown while a language's is not drawn or out of date; a table of its own.
- Owner (2026-11-17, poll 131, `decisions-made-product-71.md`): drawn only once every counted text is translated. Looks: the Pictures group (poll 118, `decisions-made-product-70.md`), the Languages list (poll 130), the queue (poll 140, `decisions-made-product-74.md`).
- Owner (2026-11-26, poll 229, `decisions-made-product-113.md`): a longer translation grows into the free room, wraps, then shrinks to its floor, marked "Look by hand"; one language's texts are corrected by hand.
- Architect (2026-11-16, message 6748): no right-to-left language at first; texts as owner type `file`, so a page's same words are one string; only a picture a page has shown is counted, sent and drawn. A language's picture is a `files` row in the source's folder, found only through `file_translation`, in no file list.

## Why these ways?
- A browser draws everything the editor draws, so it draws first; the server (`platform/image-server-draw.md`) draws only a canvas its verdict passes whole (`picture-text-auto-server.md`).
- A list in the source's document costs a JSON decode per picture per page and vanishes on a restore; a name beside it breaks on a rename, move or bin.
- Right to left: the editor has no text direction and places each letter, which cuts Arabic joining.

## What does it leave out?
- A flat picture whose letters are pixels (a scan, a PNG); words in an svg layer; an animated SVG's words, subtitles, words inside a video clip; pictures in e-mails and RSS; a Workspace canvas (its saves keep no texts).
- Places the page pass does not read: a `<style>` block, the design's custom CSS, JSON-LD `image`, a variant's photos in script data.
- Right-to-left languages; other words, font or colour for one language (`picture-text-fit-correct.md`).

## Which file holds each part?
- The store: `picture-text-translation-store.md`; the page pass: `picture-text-translation-page.md`, its videos `picture-text-translation-page-video.md`.
- The automatic draw: `picture-text-auto-draw.md`; rows, jobs, keep: `picture-text-auto-rows.md`; the panel's: `picture-text-auto-panel.md`; the server's: `picture-text-auto-server.md`.
- The Pictures group: `picture-text-translation-group.md`; "Draw the waiting pictures": `picture-text-translation-queue.md`; moves, deletes, the bin, Disk Usage, the sweep: `picture-text-translation-doors.md`.
- The Languages list: `picture-text-translation-draw.md`; the fit: `picture-text-translation-fit-letters.md`, `picture-text-fit-*.md`; server side, hidden lists: `picture-text-translation-draw-server.md`; a photo: `picture-text-translation-draw-photo.md`.
- Animations: the store's rules `picture-text-animation-store.md`, the scenes `picture-text-animation-language.md`, the copy `picture-text-animation-copy.md`, the queue `picture-text-animation-queue.md`, the server `picture-text-animation-server.md`, its motion `picture-motion-twin.md`.
- The `[NEW]` line: named by #10208, reworded by #10474 and by PA6 (#PA6).
