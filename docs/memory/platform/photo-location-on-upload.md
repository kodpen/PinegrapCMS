---
name: photo-location-on-upload
description: A photo's location data is removed when it is uploaded - what goes, what stays, which formats, and the function a door calls
module: photo_location
---

# A photo's location data is removed when it is uploaded

## What is the rule?

A photo's location data is removed when it is uploaded. Files stored earlier
are not touched. An upload is never refused for its location.

## What goes and what stays?

The GPS part of the Exif block and the GPS fields of the XMP packet
(`…:GPS…`, attributes and elements) go. The orientation, the colour profile,
the date taken, the camera's details and the picture data stay: the picture
is not compressed again. A file that is no picture, or carries no location
(a GPS part holding only its version is none), stays the same byte for byte.

## What does a door call?

- `pg_photo_copy_new($source, $destination)`: `pg_file_copy_new()` and the
  removal in one; false, with nothing left behind, when it could not be written.
- `pg_photo_write_new($path, $bytes)`: the same for a new file from its bytes.
- `pg_photo_location_clean_file($path)`: the same for a file already in place.
- `pg_photo_location_remove($bytes)`: pure, for bytes not yet written.

Read the size for the `files` row from the disk afterwards: a PNG's length may
change. The other formats keep theirs, except when the engine wrote the file.

## Which formats?

JPEG (with the further pictures a phone appends), PNG, WebP, HEIC / HEIF /
AVIF and TIFF. Not read: BigTIFF, GIF, video (also one appended to a photo),
documents, what a maker note holds, and place names typed as text.

## How is it done without moving anything?

The bytes are cleared in place, so the file's own offsets (maker notes, HEIC
items, a second picture) stay right. Only a PNG's changed chunk is written
anew, for its checksum; an extended XMP packet gets its new digest.

## What if the location cannot be cut out?

XMP in UTF-16, an element never closed, or a compressed HEIF packet cannot be
edited. The picture then goes through `pg_process_image_file()` with
`'write' => false`, and its result is stored. Where the engine cannot write
the picture, that packet alone is blanked.

Related: docs/memory/platform/image-processing-engine.md
