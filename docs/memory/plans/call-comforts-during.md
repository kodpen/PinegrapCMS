---
name: call-comforts-during
description: Plan call-comforts, steps CLC4 and CLC5: the muted and camera-off marks, a camera in a voice call, no camera, a refused microphone, the awake screen, Tap to hear, the relay's sentence
---

## Marks on a tile (CLC4)
- Every member's tile shows a struck microphone while that member is muted and, in place of the picture, the avatar with a struck camera while their camera is off; today only one's own tile shows it. Told by signal kinds, renewed by the keep-alive as a share and a raised hand are (`workspace/calls-hand.md`).
- The marks carry `aria-label`s ("{name} is muted", "{name}'s camera is off").

## A camera in a voice call (CLC4)
- The call window of a voice call gets the camera button of a video call, off at first: "Turn the camera on". Turning it on asks the browser for the camera and sends the picture to every member; the others' tiles show it without a click of theirs. Turning it off takes the picture away again.
- The call stays the kind it started as in its lines; nobody is asked to accept the picture, since each member decides only about their own camera.

## Devices that are missing or refused (CLC5)
- A video call on a device with no camera, or with the camera refused while the microphone is allowed, joins with the voice: "No camera was found, so you joined with your voice." / "The camera is not allowed, so you joined with your voice."
- A refused or missing microphone does not join. A small dialog of the look says which one it is and how to allow it in the browser's address bar, with "Try again" (asks the browser again) and "Cancel".
- A device unplugged in the call: the window says "Your microphone was disconnected." and moves to the default one when there is one.

## A phone (CLC5)
- While a person is in a call the page keeps the screen awake (the browser's wake lock, asked again when the page comes back to sight); where the browser has none, nothing is said.
- When the browser holds back the others' sound, the window shows a filled "Tap to hear" over the tiles; a tap starts it for every member. It goes once the sound plays.

## A pair that cannot connect (CLC5)
- After the 30 s a connection stays unmade, the sentence is "The connection could not be made. One of the two networks blocks a direct connection." A person who may open the Calls card reads one more line with a link: "A relay (TURN) in Site Settings › Channels › Calls lets such calls through."
- The Calls card says the same under its relay fields while none is entered: about one pair in ten needs it.

## What a reading cannot show
- A real phone's lock screen, an iPhone's sound and the keyboard over the window are the tester's to try; each PR names what it could not check.

Related: docs/memory/plans/call-comforts.md
