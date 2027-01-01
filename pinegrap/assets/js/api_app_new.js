/**
 * Pinegrap - Enterprise Website Platform
 *
 * New application of Application Access (includes/api/app_new_view.php): a
 * window in three steps. Step 1 picks a starting point, step 2 takes the
 * details and ticks the starting point's rows, Create posts; the page then
 * shows step 3, Connect, once. A refused Create opens its step again with
 * what was typed. The token is text of the page alone: this script keeps it
 * nowhere and takes it out when the window closes or the page is left.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

(function (root) {
	'use strict';

	// How the Step line draws a step while another one is current.
	function stepState(step, current) {
		return (step < current) ? 'done' : ((step === current) ? 'current' : 'later');
	}

	// Whether the window may close: a token on show waits for its tick.
	//   shown: step 3 is in the page; ack: it has a tick; ticked: it is set
	function mayClose(shown, ack, ticked) {
		return !shown || !ack || ticked;
	}

	var rules = { stepState: stepState, mayClose: mayClose };

	if (typeof module !== 'undefined' && module.exports) {
		module.exports = rules;
		return;
	}

	var doc = root.document;

	// Where an agent runs (includes/api/app_agent_setup.php), here and on the
	// application window's Connect tab: the chosen way's steps and sketch, and
	// which start text the one button copies. Nothing is stored.
	doc.addEventListener('click', function (e) {
		var chosen = e.target.closest('[data-agent-way]');
		var box = chosen ? chosen.closest('[data-agent-setup]') : null;
		if (!box) { return; }
		var way = chosen.dataset.agentWay;
		box.querySelectorAll('[data-agent-way]').forEach(function (button) {
			button.setAttribute('aria-pressed', (button === chosen) ? 'true' : 'false');
		});
		box.querySelectorAll('[data-way-pane]').forEach(function (pane) { pane.hidden = (pane.dataset.wayPane !== way); });
		box.querySelectorAll('[data-way-line]').forEach(function (line) { line.hidden = (line.dataset.wayLine !== way); });
		var first = box.querySelector('[data-way-start]');
		if (!first) { return; }
		// A text a refused copy left on show belongs to the way it was for.
		box.querySelectorAll('[data-way-start]').forEach(function (text) { text.hidden = true; });
		var card = first.closest('.pg-card-inner');
		var status = card.querySelector('[role=status]');
		status.textContent = '';
		status.className = 'visually-hidden';
		card.querySelector('.api-copy').dataset.copy = '#' + box.dataset.agentSetup + '_start_' + way;
	});

	var win = doc.getElementById('api_new');
	var data = doc.getElementById('n_data');

	if (!win || !data) {
		return;
	}

	data = JSON.parse(data.textContent);

	var cards = data.cards;
	var typed = data.typed;
	var form = byId('n_form');
	var next = byId('n_next');
	var ack = byId('n_done_ack');
	var why = byId('n_done_why');
	var picked = '';
	var current = 1;
	var touched = false;

	function byId(id) {
		return doc.getElementById(id);
	}

	function show(id, on) {
		var node = byId(id);
		if (node) { node.hidden = !on; }
	}

	function startRadio() {
		return win.querySelector("input[name='start']:checked");
	}

	function pickedCard() {
		var radio = startRadio();
		return radio ? cards[radio.value] : null;
	}

	function drawStepLine(current) {
		win.querySelectorAll('#n_steps .stepper-item').forEach(function (item) {
			var state = stepState(parseInt(item.dataset.step, 10), current);
			item.classList.toggle('is-done', state === 'done');
			item.querySelector('[data-step-done]').hidden = (state !== 'done');
			if (state === 'current') { item.setAttribute('aria-current', 'step'); } else { item.removeAttribute('aria-current'); }
		});
	}

	function firstField(step) {
		if (step === 3) { return byId('nc_token_copy') || win.querySelector('#n_step_3 button') || byId('n_done'); }
		return (step === 2) ? byId('n_name') : startRadio();
	}

	function focusStep() {
		var field = firstField(current);
		if (field) { field.focus(); }
	}

	function goTo(step) {
		var last = (step === 3);
		current = step;
		var card = (step === 2) ? pickedCard() : null;
		show('n_step_1', step === 1);
		show('n_step_2', step === 2);
		['n_step_3', 'n_done_tile', 'n_head_done', 'n_done_ack_field', 'n_done'].forEach(function (id) { show(id, last); });
		show('n_head_tile', !last);
		show('n_head_main', !last);
		// A new secret for an application that exists picked nothing.
		show('n_steps_wrap', !(last && (win.dataset.doneRotated === '1')));
		show('n_back', step === 2);
		show('n_next', step === 1);
		show('n_submit', step === 2);
		show('n_cancel', step === 1);
		show('n_hint_1', step === 1);
		show('n_hint_2', step === 2);
		show('n_foot_space', !(last && ack));
		show('n_x', !(last && ack));
		show('n_head_pick', step === 1);
		show('n_head_chosen', step === 2);
		byId('n_head_tile').className = 'pg-icon-tile pg-icon-tile-lg pg-tone-' + (card ? card.tone : 'blue');
		byId('n_head_icon').className = 'bi ' + (card ? card.icon : 'bi-plug');
		win.setAttribute('aria-labelledby', last ? 'n_done_title' : 'api_new_title');
		if (last) { win.setAttribute('aria-describedby', 'n_done_sub'); } else { win.removeAttribute('aria-describedby'); }
		drawStepLine(step);
		win.querySelector('.dialog-body').scrollTop = 0;
		focusStep();
	}

	function syncNext() {
		var card = pickedCard();
		next.querySelector('.pg-btn-label').textContent = (card && card.existing) ? next.dataset.open : next.dataset.next;
	}

	// The permission rows' choices, group => 'read' or 'write'; a group that
	// is not named gets none.
	function tickRows(choices) {
		win.querySelectorAll('.api-perm').forEach(function (row) {
			var input = row.querySelector("input[value='" + (choices[row.dataset.group] || '') + "']");
			if (input) { input.checked = true; }
		});
		// The picker's rails and counts (api_app_access.js).
		if (root.pgAppAccess && root.pgAppAccess.refreshAll) { root.pgAppAccess.refreshAll(); }
	}

	// What the form posts and step 2's head say of the picked card.
	function take(card) {
		byId('n_kind').value = card.kind;
		if (root.pgAppAccess && root.pgAppAccess.setKind) { root.pgAppAccess.setKind(win, card.kind); }
		byId('n_chosen_title').textContent = card.title;
		byId('n_start_note').classList.toggle('d-none', card.id !== 'automation');
		picked = card.id;
	}

	win.querySelectorAll("input[name='start']").forEach(function (radio) {
		radio.addEventListener('change', syncNext);
	});

	next.addEventListener('click', function () {
		var card = pickedCard();
		if (!card) { return; }
		// The site serves one sign-in application: its card opens it.
		if (card.existing) {
			root.pgUI.dialog.hide(win).then(function () { root.pgApiOpenApp(card.existing); });
			return;
		}
		// A new starting point ticks its own rows; coming back to the same
		// one keeps what was changed by hand.
		if (picked !== card.id) { tickRows(card.choices); }
		take(card);
		goTo(2);
	});

	byId('n_back').addEventListener('click', function () { goTo(1); });
	byId('n_change').addEventListener('click', function () { goTo(1); });

	// Return in a field of step 1 moves on, and in step 3 posts nothing. The
	// browser checks the hidden name before it tells of a submit, so the key
	// itself is taken.
	form.addEventListener('keydown', function (e) {
		if ((e.key !== 'Enter') || (e.target.tagName !== 'INPUT') || (current === 2)) { return; }
		e.preventDefault();
		if (current === 1) { next.click(); }
	});

	// The agent's fields of "Agent in a channel" (app_agent_view.php).
	function fillAgent(agent) {
		var box = byId('n_agent');
		if (!agent || !box) { return; }
		[['na_handle', agent.handle], ['na_name', agent.name], ['na_role', agent.role], ['na_door_url', agent.door_url]].forEach(function (pair) {
			var field = byId(pair[0]);
			if (field) { field.value = pair[1]; }
		});
		if (byId('na_asked')) { byId('na_asked').checked = agent.asked; }
		if (agent.name !== '') { byId('na_name').dataset.agentTyped = '1'; }
		box.querySelectorAll("input[name='agent_channels[]']").forEach(function (channel) {
			channel.checked = agent.channels.indexOf(parseInt(channel.value, 10)) !== -1;
		});
		box.querySelectorAll("input[name='agent_door_kind']").forEach(function (door) {
			door.checked = (door.value === agent.door_kind);
			if (door.checked) { door.dispatchEvent(new Event('change', { bubbles: true })); }
		});
	}

	// Send e-mail without approval; its script (app_mail_send_view.php)
	// repaints the row from these fields on the form's change.
	function fillMail(values) {
		var box = byId('n_mail');
		if (!box || !values.mail_boxes) { return; }
		var on = values.mail_boxes.length > 0;
		box.querySelector("[data-mail-field='on']").value = on ? '1' : '';
		box.querySelector("[data-mail-field='boxes']").value = values.mail_boxes.join(',');
		box.querySelector("[data-mail-field='daily']").value = on ? String(values.mail_daily) : '';
	}

	// What a refused Create typed, over the empty form.
	function fill(back) {
		var radio = cards[back.start] ? byId('n_start_' + back.start) : null;
		if (radio) {
			radio.checked = true;
			radio.dispatchEvent(new Event('change', { bubbles: true }));
			take(cards[back.start]);
		}
		tickRows(back.values.scopes);
		fillAgent(back.agent);
		byId('n_name').value = back.values.name;
		byId('n_name').dispatchEvent(new Event('input', { bubbles: true }));
		byId('n_description').value = back.values.description;
		byId('n_ip').value = back.values.ip;
		byId('n_rate').value = back.values.rate;
		if (back.values.ip || back.values.rate) { byId('n_advanced').open = true; }
		fillMail(back.values);
		byId('n_return_hosts').value = (back.values.return_hosts || []).join('\n');
		form.dispatchEvent(new Event('change', { bubbles: true }));
	}

	// The refusal's sentence at its field until that is changed, or on top of
	// the step when it names none.
	function mark(back) {
		var field = back.focus ? byId(back.focus) : null;
		if (!back.message) { return; }
		if (!field || (typeof root.pgFieldInvalid !== 'function')) {
			var body = win.querySelector('.dialog-body');
			var note = doc.createElement('div');
			note.className = 'invalid-feedback d-block mb-5';
			note.setAttribute('role', 'alert');
			note.textContent = back.message;
			body.insertBefore(note, body.firstChild);
			form.addEventListener('input', function () { note.remove(); }, { once: true });
			return;
		}
		root.pgFieldInvalid(field, true, back.message);
		field.addEventListener((field.type === 'checkbox') ? 'change' : 'input', function () { root.pgFieldInvalid(field, false); }, { once: true });
		var shut = field.closest('details');
		if (shut) { shut.open = true; }
		field.focus();
		field.scrollIntoView({ block: 'center' });
	}

	function free() {
		return mayClose(!!byId('n_step_3'), !!ack, !!ack && ack.checked);
	}

	function sayWhy() {
		why.textContent = why.dataset.text;
		ack.focus();
	}

	// Takes the one-time values out of the page.
	function forget() {
		var step = byId('n_step_3');
		if (step) { step.remove(); }
		return !!step;
	}

	function start() {
		var dialog = root.pgUI.dialog;
		var back = (typed && !byId('n_step_3')) ? typed : null;

		dialog.on(win, 'show', function () {
			touched = false;
			goTo(byId('n_step_3') ? 3 : ((back && cards[back.start]) ? back.step : 1));
			syncNext();
		});

		// Nothing in a closed dialog takes focus, so the first step's waits;
		// a person already at work in the window keeps their place.
		dialog.on(win, 'shown', function () { if (!touched) { focusStep(); } });
		['keydown', 'pointerdown', 'input'].forEach(function (type) {
			win.addEventListener(type, function () { touched = true; }, true);
		});

		if (ack) {
			ack.addEventListener('change', function () {
				byId('n_done').disabled = !ack.checked;
				if (ack.checked) { why.textContent = ''; }
			});
			dialog.on(win, 'hide', function (e) {
				if (free()) { return; }
				e.preventDefault();
				sayWhy();
			});
		}

		dialog.on(win, 'hidden', function () {
			// A browser closes a dialog at a second Escape without asking the
			// page: the window opens again rather than lose the token.
			if (!free()) {
				dialog.show(win).then(sayWhy);
				return;
			}
			if (forget()) {
				var opener = doc.querySelector('[data-bs-target="#api_new"]');
				if (opener) { opener.focus(); }
			}
		});

		if (byId('n_done')) {
			byId('n_done').addEventListener('click', function () { dialog.hide(win); });
			// Back shows a page the browser may have kept: the values are gone
			// from it, and the window with them.
			root.addEventListener('pagehide', forget);
			root.addEventListener('pageshow', function (e) {
				if (e.persisted && win.open) { dialog.hide(win); }
			});
		}

		if (back) { fill(back); }

		if (back || byId('n_step_3')) {
			dialog.show(win).then(function () {
				if (back) { mark(back); }
				back = null;
			});
		}
	}

	if (doc.readyState === 'complete') { start(); } else { root.addEventListener('load', start); }
}(typeof window !== 'undefined' ? window : this));
