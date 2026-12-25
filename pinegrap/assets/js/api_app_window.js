/**
 * Pinegrap - Enterprise Website Platform
 *
 * The window an application of Application Access opens in
 * (includes/api/app_drawer_view.php): which tab holds a change that is not
 * saved, the buttons of the foot by tab, and the question before a change
 * is dropped. The values themselves are read by window.PGFormKeeper
 * (pg_form_keeper.js); nothing is kept beyond the page.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

(function (root) {
	'use strict';

	// What each post of the window's form saves; a post that is not named
	// saves none of the tabs.
	var SAVES = {
		update: ['d_general', 'd_perms'],
		agent_setup: ['d_agent'],
		webhook_create: ['d_hooks']
	};

	// The tabs whose content differs from what the window opened with.
	// before, now: pane id => snapshot
	function changedTabs(before, now) {
		return Object.keys(now).filter(function (id) { return before[id] !== now[id]; });
	}

	// The changed tabs a post would drop. Deleting the application drops
	// them on purpose and has asked already.
	function dropped(action, changed) {
		if (action === 'delete') { return []; }
		var saved = SAVES[action] || [];
		return changed.filter(function (id) { return saved.indexOf(id) < 0; });
	}

	// Close alone where Save would save nothing: a locked application, the
	// Connect tab, the AI agent tab with its own button.
	function closesAlone(tab, locked) {
		return !!locked || tab === 'd_connect' || tab === 'd_agent';
	}

	var rules = { changedTabs: changedTabs, dropped: dropped, closesAlone: closesAlone };

	if (typeof module !== 'undefined' && module.exports) { module.exports = rules; }

	var win = root.document ? root.document.getElementById('api_window') : null;
	if (!win) { return; }

	var form = win.querySelector('form');
	var before = null;
	var locked = false;
	var leaving = false;
	var asking = false;
	var passed = false;

	function never() { return false; }

	// The rails of an area only mirror their rows; the subscription form's
	// fields count while it is open.
	function read() {
		var now = {};
		win.querySelectorAll('.tab-pane').forEach(function (pane) {
			var controls = Array.prototype.filter.call(pane.querySelectorAll('input, select, textarea'), function (control) {
				return !control.hasAttribute('data-area-level') && !control.closest('.api-hook-form.d-none');
			});
			now[pane.id] = root.PGFormKeeper.snapshot(controls, never, never);
		});
		return now;
	}

	function changed() {
		return (before && !locked) ? changedTabs(before, read()) : [];
	}

	function paint() {
		var tabs = changed();
		win.querySelectorAll('.api-tab-mark').forEach(function (mark) {
			mark.hidden = tabs.indexOf(mark.dataset.markOf) < 0;
		});
	}

	function later() { setTimeout(paint, 0); }

	function foot(tab) {
		var alone = closesAlone(tab, locked);
		root.document.getElementById('d_close').hidden = !alone;
		root.document.getElementById('d_cancel').hidden = alone;
		root.document.getElementById('d_save').hidden = alone;
	}

	function shownTab() {
		var tab = win.querySelector('.pg-seg-item.active');
		return tab ? tab.dataset.bsTarget.slice(1) : '';
	}

	function ask(message) {
		return root.pgConfirm({
			look: 'a',
			variant: 'danger',
			title: win.dataset.unsaved,
			message: message,
			confirmText: win.dataset.discard,
			cancelText: win.dataset.keep,
			afterClose: true
		});
	}

	win.addEventListener('input', later);
	win.addEventListener('change', later);
	win.addEventListener('click', later);
	win.addEventListener('shown.bs.tab', function () { foot(shownTab()); });

	form.addEventListener('submit', function (e) {
		if (e.defaultPrevented) { return; }
		var submitter = e.submitter;
		var action = (submitter && submitter.name === 'api_action') ? submitter.value : root.document.getElementById('d_action').value;
		if (passed || !dropped(action, changed()).length) { leaving = true; return; }
		e.preventDefault();
		if (asking) { return; }
		asking = true;
		ask(win.dataset.losesPost).then(function (yes) {
			asking = false;
			if (!yes) { return; }
			passed = true;
			form.requestSubmit(submitter || undefined);
			passed = false;
		});
	});

	function guard() {
		root.pgUI.dialog.on(win, 'hide', function (e) {
			if (e.target !== win || leaving || !changed().length) { return; }
			e.preventDefault();
			if (asking) { return; }
			asking = true;
			ask(win.dataset.losesClose).then(function (yes) {
				asking = false;
				if (!yes) { return; }
				leaving = true;
				root.pgUI.dialog.hide(win);
			});
		});

		// A browser may close a dialog by itself on a repeated Back or
		// Escape, without "hide": the question comes then, and what was
		// typed is still in the fields.
		root.pgUI.dialog.on(win, 'hidden', function (e) {
			if (e.target !== win) { return; }
			if (leaving || asking || !changed().length) {
				before = null;
				leaving = false;
				return;
			}
			asking = true;
			ask(win.dataset.losesClose).then(function (yes) {
				asking = false;
				if (yes) { before = null; } else { root.pgUI.dialog.show(win); }
			});
		});

		// "Send e-mail without approval" writes its fields once its own
		// dialog has closed.
		var mail = root.document.getElementById('api_mail_send_dialog');
		if (mail) { root.pgUI.dialog.on(mail, 'hidden', later); }
	}

	if (root.pgUI.ready) { root.pgUI.ready(guard); } else { guard(); }

	root.pgAppWindow = {
		// The fields hold what is stored: from here on a difference is a
		// change that is not saved.
		opened: function (isLocked) {
			locked = !!isLocked;
			leaving = false;
			before = read();
			paint();
			if (root.pgFormKeeper) { root.pgFormKeeper.saved(form); }
		},
		paint: paint,
		foot: foot,
		// Before a post the screen sends by itself; true when it may go.
		maySend: function (action) {
			if (!dropped(action, changed()).length) {
				leaving = true;
				return Promise.resolve(true);
			}
			return ask(win.dataset.losesPost).then(function (yes) {
				leaving = !!yes;
				return !!yes;
			});
		}
	};
}(typeof window !== 'undefined' ? window : this));
