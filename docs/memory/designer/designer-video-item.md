---
name: designer-video-item
description: Palette > Content > Video: a <video> with controls, no autoplay; its panel (file, poster, "Use a frame of the video", switches), "Fill its box", what a player holds
---

## What does the Video item add?
- Palette > Content > Video (#8744): `<video class="d-block w-100 h-auto" controls preload="metadata" playsinline>`, layer name "Video". No `autoplay` attribute: the panel's Play by itself is the only way a video starts by itself ([[designer-video-autoplay]]).
- `preload="metadata"` loads the first frame and the length, not the film; `playsinline` keeps it in the page on an iPhone.

## Where are its file and poster picked?
- The Video panel (`propsVideoOptions()`, shown for every `<video>` node). Video file > Select opens the file manager picker on its Files tab: `sdOpenFilePicker(field, prop, 'file')` adds `&type=file`. The picker keeps that tab for the session, as a click on the tab does. A pick writes the file's address (`/film.mp4`).
- Poster image > Select opens the image picker (`sdOpenImagePicker`). Title, the Controls, Loop and Muted switches and Preload (Browser default, None, Metadata only, Whole file) write the attributes.
- A src or poster bound to a record field (in a widget, [[bound-media-src]]) shows "From a record field" instead of its field; it is edited in the Data panel.

## What does "Use a frame of the video" do?
- Since #14735: a switch under Poster image, help text "The cover follows the video, in every language." On, the poster is the file's own frame, `<file>?w=1440&f=webp` (`_sdVideoFramePoster()`), answered by `get_file.php` (`platform/video-frame-facts.md`); the Poster image row is hidden and the canvas shows the frame.
- Offered only while the file is this site's MP4 or WebM, root-relative right below the site path (`_sdVideoFrameSource()`, the page pass's rule), the server reads frames (`sdDesign.videoFrames` = `pg_ffmpeg_can()['clips']`, `includes/designer_screen.php`), and neither src nor poster is bound. Else the panel is as before.
- The switch reads the poster: on when it equals the frame address of the current file (`_sdVideoUsesFrame()`). A new file picked while on moves the poster to the new file's frame, or clears it for a file with no frame. Off clears the poster.
- Binding the file to a record field while on removes that poster (`_sdVideoBindingDropsFrame()` in `_sdNodeSetBinding()`); before, every record showed the old file's frame.
- In another language the page pass swaps that poster with the video's copy (`core/picture-text-translation-page-video.md`), so each language shows its own copy's frame.

## How does a video fill a hero?
- "Fill its box" adds `position-absolute top-0 start-0 w-100 h-100 object-fit-cover z-n1`. A class of the same family (position, inset, width, height, object-fit, z) gives way: `h-auto` would beat `h-100`. Off gives back `w-100 h-auto`.
- It also turns Controls off, and the Controls row hides while the fill is on: the box's content covers the player.
- The box it sits in (semantic, container, row or column) gets `position-relative` unless a position, `fixed-*` or `sticky-*` class places it, and `z-0` unless it has a z class. The box becomes the video's stacking context, so the video paints above the box's background and under its content. Turning the fill off leaves those two classes.
- Full-Screen Media hero (B1 `spotlight-media`): drop the Video into the section beside its overlay and turn on Fill its box.

## What may a player hold?
- `canDrop()` Rule 7: inside `<video>` or `<audio>` only `<source>` and `<track>`. Anything else is fallback content that no current browser shows, so a heading dropped there vanished.
- `setupInlineEditing()` skips `<video>` and `<audio>`: before #8744 a player without children showed "Double-click to edit" and a text cursor, and a double-click typed text into it.

## Where is it tested?
- `tests/designer_video_item_test.php`: the palette item, the picker tab, the fill helpers, the panel, the frame poster and its switch. `tests/designer_inline_drop_test.php`: Rule 7.
