/**
 * Pinegrap - Enterprise Website Platform
 *
 * Live pictures of designs and templates (window.PGLivePicture): a box
 * printed by pg_design_live_picture() (includes/fn/design_previews.php)
 * shows the real page, drawn at 1280x800 in a frame and scaled to the box.
 *
 * - The frame is made only when its box comes into view
 *   (IntersectionObserver), and only LIMIT frames load at a time: each page
 *   is drawn on the server, and a screen of boxes started together (the
 *   New design window's templates) overloaded shared hosting. The next box
 *   starts when a frame fires load or times out, the boxes in view before
 *   the ones just below it; a box that left the view before its turn waits
 *   until it comes back (order(), pure).
 * - The frame is script-free (sandbox=""), not focusable
 *   (tabindex="-1"), hidden from assistive technology (the box carries the
 *   label) and never takes a click (the box's parent handles it).
 * - The box keeps its scale as it resizes (ResizeObserver).
 * - Until the page arrives the box shows a quiet wait state; after 12
 *   seconds without it, the box's fallback (a drawing) takes its place.
 * - set(el, src) swaps a box to another page (another look or palette)
 *   through the same queue; a box still waiting keeps one place in it.
 * - scan(scope) finds the boxes in markup added later; it runs once on load.
 *
 * Served minified as assets/js/pg_live_picture.min.js (pg_js_bundles(),
 * includes/fn/output.php); after editing run `php tools/build_js.php`.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */
(function (window, document) {
	'use strict';

	var WAIT_MS = 12000;
	// Frames loading at once.
	var LIMIT = 2;
	var observer = null;
	var sizer = null;
	// Boxes waiting for a frame, in the order they asked, and the number of
	// frames loading now.
	var queue = [];
	var running = 0;
	var pumpSoon = null;

	// Which waiting boxes start now: up to `limit - busy` of `items`, each
	// {view: 2 in view, 1 just below or above it (the observer's margin),
	// 0 out of view}, the ones in view first, then in the order they
	// asked; a box out of view is passed over. Returns their indexes. Pure.
	function order(items, busy, limit) {
		var free = Math.max(0, (limit | 0) - (busy | 0));
		var picked = [];
		for (var want = 2; want >= 1 && picked.length < free; want--) {
			for (var i = 0; i < items.length && picked.length < free; i++) {
				if (items[i] && items[i].view === want) {
					picked.push(i);
				}
			}
		}
		return picked;
	}

	function frameSize(box) {
		return {
			width: parseInt(box.getAttribute('data-width'), 10) || 1280,
			height: parseInt(box.getAttribute('data-height'), 10) || 800
		};
	}

	// The frame drawn at its full size, scaled down to the box's width.
	function fit(box) {
		var frame = box.querySelector('iframe');
		if (!frame || !box.clientWidth) {
			return;
		}
		var size = frameSize(box);
		frame.style.transform = 'scale(' + (box.clientWidth / size.width) + ')';
	}

	// The box's frame stopped loading (load or timeout): its place goes to
	// the next box, or back to this one when its address changed meanwhile.
	function release(box) {
		if (!box._pgLiveRunning) {
			return;
		}
		box._pgLiveRunning = false;
		running = Math.max(0, running - 1);
		if (box._pgLiveAgain) {
			box._pgLiveAgain = false;
			enqueue(box);
		}
		schedule();
	}

	// The queue moves on the next turn, so a batch of set() calls (a new
	// look for every card) settles before any frame starts.
	function schedule() {
		if (pumpSoon === null) {
			pumpSoon = setTimeout(function () {
				pumpSoon = null;
				pump();
			}, 0);
		}
	}

	// The fallback takes the frame's place; a box given another address
	// meanwhile then waits for that one (release()).
	function fail(box) {
		box.classList.remove('pg-loading');
		box.classList.add('pg-failed');
		var frame = box.querySelector('iframe');
		if (frame) {
			frame.parentNode.removeChild(frame);
		}
		var fallback = box.querySelector('.pg-live-picture-fallback');
		if (fallback) {
			fallback.hidden = false;
		}
		release(box);
	}

	// Makes the box's frame for its address (data-src); it holds one of the
	// LIMIT places until it fires load or times out.
	function load(box) {
		var src = box.getAttribute('data-src') || '';
		var old = box.querySelector('iframe');
		if (old) {
			old.parentNode.removeChild(old);
		}
		clearTimeout(box._pgLiveTimer);
		box.classList.remove('pg-failed', 'pg-loaded');
		var fallback = box.querySelector('.pg-live-picture-fallback');
		if (fallback) {
			fallback.hidden = true;
		}
		if (!src) {
			fail(box);
			return;
		}
		var size = frameSize(box);
		var frame = document.createElement('iframe');
		frame.setAttribute('sandbox', '');
		frame.setAttribute('tabindex', '-1');
		frame.setAttribute('aria-hidden', 'true');
		frame.setAttribute('referrerpolicy', 'same-origin');
		frame.style.width = size.width + 'px';
		frame.style.height = size.height + 'px';
		box.classList.add('pg-loading');
		frame.addEventListener('load', function () {
			if (box.querySelector('iframe') !== frame) {
				return;
			}
			clearTimeout(box._pgLiveTimer);
			box.classList.remove('pg-loading');
			box.classList.add('pg-loaded');
			release(box);
		});
		box._pgLiveTimer = setTimeout(function () {
			if (box.querySelector('iframe') === frame && !box.classList.contains('pg-loaded')) {
				fail(box);
			}
		}, WAIT_MS);
		box._pgLiveRunning = true;
		running++;
		// The address goes on before the frame enters the page: a frame
		// inserted without one fires load at once for its blank page, which
		// would free its place before the real page arrived.
		frame.src = src;
		box.insertBefore(frame, box.firstChild);
		fit(box);
	}

	// How far the box is from the view: 2 in it, 1 within the observer's
	// margin, 0 out of it (or hidden, as in a closed window or tab).
	function viewOf(box) {
		if (!box._pgLiveNear) {
			return 0;
		}
		var r = box.getBoundingClientRect();
		var h = window.innerHeight || document.documentElement.clientHeight;
		if (!r.width && !r.height) {
			return 0;
		}
		return (r.bottom > 0 && r.top < h) ? 2 : 1;
	}

	// Starts the frames there is room for.
	function pump() {
		if (running >= LIMIT || !queue.length) {
			return;
		}
		var items = [];
		for (var i = 0; i < queue.length; i++) {
			items.push({ view: viewOf(queue[i]) });
		}
		var picked = order(items, running, LIMIT);
		var start = [];
		for (var j = 0; j < picked.length; j++) {
			start.push(queue[picked[j]]);
		}
		for (var k = 0; k < start.length; k++) {
			queue.splice(queue.indexOf(start[k]), 1);
			start[k]._pgLiveQueued = false;
			load(start[k]);
		}
	}

	// Puts the box in line for a frame of its current address; a box
	// already waiting keeps its one place. A box whose frame is still
	// loading keeps it until it ends and then waits again: removing the
	// frame would not stop the page being drawn on the server.
	function enqueue(box) {
		if (box._pgLiveRunning) {
			box._pgLiveAgain = true;
			return;
		}
		var frame = box.querySelector('iframe');
		if (frame) {
			frame.parentNode.removeChild(frame);
		}
		clearTimeout(box._pgLiveTimer);
		box.classList.remove('pg-failed', 'pg-loaded');
		box.classList.add('pg-loading');
		if (!box._pgLiveQueued) {
			box._pgLiveQueued = true;
			queue.push(box);
		}
		schedule();
	}

	function seen(box) {
		box._pgLiveNear = true;
		if (box._pgLiveSeen) {
			// Back in view while still waiting.
			schedule();
			return;
		}
		box._pgLiveSeen = true;
		enqueue(box);
	}

	function watch(box) {
		if (box._pgLiveWatched) {
			return;
		}
		box._pgLiveWatched = true;
		if (!box.getAttribute('data-src')) {
			fail(box);
			return;
		}
		if (sizer) {
			sizer.observe(box);
		}
		if (observer) {
			observer.observe(box);
		} else {
			seen(box);
		}
	}

	function scan(scope) {
		var root = scope || document;
		var boxes = root.querySelectorAll ? root.querySelectorAll('[data-pg-live-picture]') : [];
		for (var i = 0; i < boxes.length; i++) {
			watch(boxes[i]);
		}
		if (root.nodeType === 1 && root.hasAttribute('data-pg-live-picture')) {
			watch(root);
		}
	}

	// Points a box at another page; drawn now when the box was already seen.
	function set(box, src) {
		if (!box) {
			return;
		}
		if ((box.getAttribute('data-src') || '') === (src || '') && box._pgLiveSeen) {
			return;
		}
		box.setAttribute('data-src', src || '');
		if (!box.querySelector('.pg-live-picture-wait')) {
			var wait = document.createElement('div');
			wait.className = 'pg-live-picture-wait';
			wait.setAttribute('aria-hidden', 'true');
			box.appendChild(wait);
		}
		if (!box._pgLiveWatched) {
			watch(box);
		} else if (!src) {
			if (box._pgLiveQueued) {
				queue.splice(queue.indexOf(box), 1);
				box._pgLiveQueued = false;
			}
			box._pgLiveAgain = false;
			fail(box);
		} else if (box._pgLiveSeen) {
			enqueue(box);
		} else {
			box.classList.remove('pg-failed');
			if (sizer) {
				sizer.observe(box);
			}
			if (observer) {
				observer.observe(box);
			}
		}
	}

	if ('IntersectionObserver' in window) {
		observer = new IntersectionObserver(function (entries) {
			for (var i = 0; i < entries.length; i++) {
				if (entries[i].isIntersecting) {
					seen(entries[i].target);
				} else {
					// Out of view: a box still waiting is passed over.
					entries[i].target._pgLiveNear = false;
				}
			}
		}, { rootMargin: '200px 0px' });
	}
	if ('ResizeObserver' in window) {
		sizer = new ResizeObserver(function (entries) {
			for (var i = 0; i < entries.length; i++) {
				fit(entries[i].target);
			}
		});
	} else {
		window.addEventListener('resize', function () {
			var boxes = document.querySelectorAll('[data-pg-live-picture]');
			for (var i = 0; i < boxes.length; i++) {
				fit(boxes[i]);
			}
		});
	}

	window.PGLivePicture = { scan: scan, set: set, fit: fit, order: order, LIMIT: LIMIT };

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', function () { scan(document); });
	} else {
		scan(document);
	}
})(window, document);
