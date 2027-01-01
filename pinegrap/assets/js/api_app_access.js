/**
 * Pinegrap - Enterprise Website Platform
 *
 * The permission picker of Application Access
 * (includes/api/app_permissions_view.php): an area's rail that sets its
 * permissions, the mixed state, the search, the three bulk buttons and
 * "What this application can do", and the firewall's limit under "Requests
 * per minute" (rateNotes()). An assistant's permission window
 * (includes/workspace/assistants_permission_window.php) is the same picker
 * with a fourth stop, "alone", and a summary by level. bulkChoice(), areaChoice() and
 * moneyCount() are the twins of api_app_bulk_choice(), api_app_area_choice()
 * and api_app_bulk_money_count() in includes/api/app_access.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

(function (root) {
	'use strict';

	// The settings dialog brings the tag again with its pane.
	if (root.pgAppAccess) { return; }

	// groups: key => {read: bool, write: bool, by_hand: bool}; which: none,
	// read, write. Returns key => '', 'read' or 'write'; for write a group
	// given by hand alone is left out, so it stays as it is.
	function bulkChoice(groups, which) {
		var choices = {};
		Object.keys(groups).forEach(function (key) {
			var read = !!groups[key].read;
			var write = !!groups[key].write;
			if (which === 'write' && groups[key].by_hand) { return; }
			if (which === 'read') {
				choices[key] = read ? 'read' : '';
			} else if (which === 'write') {
				choices[key] = write ? 'write' : (read ? 'read' : '');
			} else {
				choices[key] = '';
			}
		});
		return choices;
	}

	// The level ('', 'read', 'write') that gives an area's groups exactly
	// these choices, or 'custom'.
	function areaChoice(groups, choices) {
		var levels = ['', 'read', 'write'].filter(function (level) {
			var bulk = bulkChoice(groups, level);
			return Object.keys(bulk).every(function (key) { return bulk[key] === (choices[key] || ''); });
		});
		return levels.length ? levels[0] : 'custom';
	}

	// money: key => the level whose scope moves money ('read', 'write', '').
	function moneyCount(choices, money) {
		var count = 0;
		Object.keys(choices).forEach(function (key) {
			var level = money[key] || '';
			if ((choices[key] === 'write' && level !== '') || (choices[key] === 'read' && level === 'read')) {
				count++;
			}
		});
		return count;
	}

	root.pgAppAccess = { bulkChoice: bulkChoice, areaChoice: areaChoice, moneyCount: moneyCount };

	if (typeof document === 'undefined') {
		return;
	}

	function fill(template, values) {
		return template.replace(/\{var:(\d+)\}/g, function (all, n) {
			return String(values[Number(n) - 1]);
		});
	}

	function chosen(row) {
		var input = row.querySelector('input[type="radio"]:checked');
		return input ? input.value : '';
	}

	// The rows of a part, without those for another kind of application than
	// the one its picker stands for: they count nowhere and nothing sets them.
	function rowsOf(part) {
		var kind = part.closest('[data-pg-app-access]').dataset.kind || '';
		return Array.prototype.filter.call(part.querySelectorAll('.api-perm'), function (row) {
			return !row.dataset.onlyKind || row.dataset.onlyKind === kind;
		});
	}

	// The kind of application ('server', 'device', 'oauth') the pickers inside
	// box stand for now. A row marked for one kind (data-only-kind, from the
	// permission list) is shown and posted for that kind alone.
	function setKind(box, kind) {
		box.querySelectorAll('[data-pg-app-access]').forEach(function (picker) {
			picker.dataset.kind = kind;
			picker.querySelectorAll('.api-perm[data-only-kind]').forEach(function (row) {
				var on = (row.dataset.onlyKind === kind);
				row.hidden = !on;
				row.querySelectorAll('input[type="radio"]').forEach(function (input) { input.disabled = !on; });
			});
			if (picker.pgReady) { refresh(picker); }
		});
	}

	// The rows a bulk button or an area's rail acts on: those of the part,
	// with a search typed only the ones it shows.
	function shownRows(part) {
		return rowsOf(part).filter(function (row) { return !row.hidden; });
	}

	// What the rows offer, hold and move money at, by group.
	function shape(rows) {
		var out = { groups: {}, choices: {}, money: {} };
		rows.forEach(function (row) {
			var key = row.dataset.group;
			out.groups[key] = { read: row.dataset.read === '1', write: row.dataset.write === '1', by_hand: row.dataset.byHand !== undefined };
			out.choices[key] = chosen(row);
			out.money[key] = row.dataset.money || '';
		});
		return out;
	}

	function on(choices) {
		return Object.keys(choices).filter(function (key) { return choices[key] !== ''; }).length;
	}

	// The names of the rows that hold a permission moving money at these choices.
	function moneyNames(rows, choices, money) {
		return rows.filter(function (row) {
			var one = {};
			one[row.dataset.group] = choices[row.dataset.group];
			return moneyCount(one, money) === 1;
		}).map(function (row) { return row.querySelector('[data-perm-name]').textContent; });
	}

	// An area's rail and its "Custom" line, from its rows.
	function drawArea(picker, area) {
		var part = shape(rowsOf(area));
		var level = areaChoice(part.groups, part.choices);
		var radios = area.querySelectorAll('[data-area-level]');
		radios.forEach(function (radio) { radio.checked = (radio.value === level); });
		window.pgReach.draw(radios[0].closest('[data-pg-reach]'));
		area.querySelector('[data-area-state]').textContent = (level === 'custom')
			? fill(picker.dataset.customText, [on(part.choices), Object.keys(part.choices).length]) : '';
	}

	// "What this application can do": a line an area that has a permission,
	// under it the names of those that move money.
	function drawSummary(picker) {
		var box = picker.querySelector('.api-pick-sum');
		if (box.querySelector('[data-sum-level]')) {
			drawLevels(picker, box);
			return;
		}
		var list = box.querySelector('[data-pick-sum]');
		var line = box.querySelector('template').content.firstElementChild;
		list.textContent = '';
		picker.querySelectorAll('.api-pick-area').forEach(function (area) {
			var rows = rowsOf(area);
			var part = shape(rows);
			if (on(part.choices) === 0) { return; }
			var names = moneyNames(rows, part.choices, part.money);
			var writes = Object.keys(part.choices).some(function (key) { return part.choices[key] === 'write'; });
			var item = line.cloneNode(true);
			item.querySelector('[data-sum-words]').textContent = JSON.parse(area.dataset.words)[(writes ? 'write' : 'read') + (names.length ? '_money' : '')];
			item.querySelector('small').hidden = (names.length === 0);
			item.querySelector('[data-sum-money]').textContent = names.join(', ');
			list.appendChild(item);
		});
		box.querySelector('[data-pick-sum-none]').hidden = (list.children.length !== 0);
	}

	// The summary by level (data-sum-level: read, write, alone): the areas
	// that stand at it whole by their name, else the permissions that do.
	function drawLevels(picker, box) {
		var names = { read: [], write: [], alone: [] };
		picker.querySelectorAll('.api-pick-area').forEach(function (area) {
			var rows = rowsOf(area);
			var part = shape(rows);
			var whole = areaChoice(part.groups, part.choices);
			if (names[whole] && rows.length > 1) {
				names[whole].push(area.querySelector('.api-pick-what b').textContent);
				return;
			}
			rows.forEach(function (row) {
				var level = part.choices[row.dataset.group];
				if (names[level]) { names[level].push(row.querySelector('[data-perm-name]').textContent); }
			});
		});
		var any = false;
		box.querySelectorAll('[data-sum-level]').forEach(function (line) {
			var here = names[line.dataset.sumLevel];
			line.hidden = (here.length === 0);
			line.querySelector('[data-sum-names]').textContent = here.join(', ');
			any = any || (here.length !== 0);
		});
		box.querySelector('[data-pick-sum-none]').hidden = any;
	}

	function countText(picker) {
		var choices = shape(rowsOf(picker)).choices;
		return fill(picker.dataset.countText, [on(choices), Object.keys(choices).length]);
	}

	// Everything drawn from the radios.
	function refresh(picker) {
		rowsOf(picker).forEach(function (row) { window.pgReach.draw(row.querySelector('[data-pg-reach]')); });
		picker.querySelectorAll('.api-pick-area').forEach(function (area) { drawArea(picker, area); });
		picker.querySelector('[data-pick-count]').textContent = countText(picker);
		drawSummary(picker);
	}

	// Said to a screen reader after a change it would not hear otherwise.
	function say(picker, text) {
		picker.querySelector('[data-pick-said]').textContent = text;
	}

	// Gives the rows their choices. Each changed radio sends its change
	// event, as a click on it would.
	function apply(rows, choices) {
		rows.forEach(function (row) {
			var input = row.querySelector('input[type="radio"][value="' + choices[row.dataset.group] + '"]');
			if (input && !input.checked) {
				input.checked = true;
				input.dispatchEvent(new Event('change', { bubbles: true }));
			}
		});
	}

	// A bulk button. "All write" asks first when it would give permissions
	// that move money and are not held yet.
	function applyBulk(picker, which) {
		var rows = shownRows(picker);
		var part = shape(rows);
		var choices = bulkChoice(part.groups, which);
		var held = moneyNames(rows, part.choices, part.money);
		var fresh = moneyNames(rows, choices, part.money).filter(function (name) { return held.indexOf(name) === -1; });
		var go = function () {
			picker.pgBusy = true;
			apply(rows, choices);
			picker.pgBusy = false;
			refresh(picker);
			say(picker, countText(picker));
		};
		if (which !== 'write' || fresh.length === 0) {
			go();
			return;
		}
		window.pgConfirm({
			look: 'a',
			variant: 'primary',
			title: picker.dataset.moneyTitle,
			message: fill(picker.dataset.moneyText, [fresh.length, fresh.join(', ')]),
			confirmText: picker.dataset.moneyYes,
			afterClose: true
		}).then(function (yes) { if (yes) { go(); } });
	}

	// A radio of the picker changed by hand: an area's rail sets its rows, a
	// row's rail may turn its area mixed.
	function changed(picker, input) {
		var area = input.closest('.api-pick-area');
		if (picker.pgBusy || !area) { return; }
		var rail = input.hasAttribute('data-area-level');
		if (rail) {
			var rows = shownRows(area);
			picker.pgBusy = true;
			apply(rows, bulkChoice(shape(rows).groups, input.value));
			picker.pgBusy = false;
		}
		refresh(picker);
		// The rail that was moved names its own level; a row's does not say
		// what became of its area, nor does a rail that a search held back.
		var level = area.querySelector('[data-area-level]:checked');
		var state = level ? level.closest('label').title : area.querySelector('[data-area-state]').textContent;
		if (!rail || !level) {
			say(picker, area.querySelector('.api-pick-what b').textContent + ': ' + state);
		}
		// The focused stop stays the one the keys start from.
		if (rail && !level) { input.focus(); }
	}

	function toggle(area, open) {
		area.querySelector('[data-pick-toggle]').setAttribute('aria-expanded', open ? 'true' : 'false');
		area.querySelector('.api-pick-rows').hidden = !open;
	}

	function isOpen(area) {
		return area.querySelector('[data-pick-toggle]').getAttribute('aria-expanded') === 'true';
	}

	// Shows the rows that hold every word and opens their areas. The areas
	// are open or shut again as they were once the box is empty.
	function search(picker, text) {
		var words = window.pgFoldTR(text).split(/\s+/).filter(Boolean);
		var areas = picker.querySelectorAll('.api-pick-area');
		var shown = 0;
		if (words.length && !picker.pgOpen) {
			picker.pgOpen = Array.prototype.map.call(areas, isOpen);
		}
		areas.forEach(function (area, index) {
			var areaTitle = area.querySelector('.api-pick-what b').textContent;
			var hits = 0;
			rowsOf(area).forEach(function (row) {
				var hay = window.pgFoldTR(row.querySelector('.api-perm-text').textContent + ' ' + areaTitle);
				row.hidden = !words.every(function (word) { return hay.indexOf(word) !== -1; });
				if (!row.hidden) { hits++; }
			});
			area.hidden = (hits === 0);
			if (words.length) {
				toggle(area, hits !== 0);
			} else if (picker.pgOpen) {
				toggle(area, picker.pgOpen[index]);
			}
			shown += hits;
		});
		if (!words.length) { picker.pgOpen = null; }
		picker.querySelector('[data-pick-empty]').hidden = (shown !== 0);
		say(picker, shown === 0 ? picker.querySelector('[data-pick-empty]').textContent : '');
	}

	// Puts the radios back where the page drew them: a drawer's Cancel.
	function reset(picker) {
		picker.pgBusy = true;
		rowsOf(picker).forEach(function (row) {
			row.querySelectorAll('input[type="radio"]').forEach(function (input) {
				if (input.defaultChecked && !input.checked) {
					input.checked = true;
					input.dispatchEvent(new Event('change', { bubbles: true }));
				}
			});
		});
		picker.pgBusy = false;
		refresh(picker);
	}

	function init(picker) {
		picker.pgReady = true;
		var box = picker.querySelector('[data-pick-search]');
		box.addEventListener('input', function () { search(picker, box.value); });
		// Return in the box searches; it never posts the form around it.
		box.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); } });
		picker.addEventListener('change', function (e) {
			if (e.target.matches('[data-pg-reach] input')) { changed(picker, e.target); }
		});
		picker.addEventListener('click', function (e) {
			var button = e.target.closest('[data-bulk]');
			var chevron = e.target.closest('[data-pick-toggle]');
			if (button) {
				applyBulk(picker, button.dataset.bulk);
			} else if (chevron) {
				toggle(chevron.closest('.api-pick-area'), chevron.getAttribute('aria-expanded') !== 'true');
			}
		});
		refresh(picker);
	}

	// The line under "Requests per minute" (api_app_rate_note_html()) stands
	// while the number typed is above the firewall's own limit.
	function rateNotes() {
		document.querySelectorAll('[data-pg-rate-note]').forEach(function (note) {
			var field = document.getElementById(note.getAttribute('data-pg-rate-note'));
			note.hidden = !field || !(Number(field.value) > Number(note.getAttribute('data-over')));
		});
	}

	// Every picker on the page now, the ones not started yet started: a part
	// read later brings its own.
	function pickers() {
		return Array.prototype.filter.call(document.querySelectorAll('[data-pg-app-access]'), function (picker) {
			if (!picker.pgReady) {
				init(picker);
			}
			return true;
		});
	}

	function start() {
		pickers();
		// The screen's own script sets the radios when it opens an
		// application or a starting point, without a change event; the picker
		// is drawn again after every click and key that may have done so.
		var later = function () { window.setTimeout(function () { pickers().forEach(refresh); }, 0); };
		// The same on request, for a script that sets the radios with no
		// click or key around it (the drawer opened again on page load).
		root.pgAppAccess.setKind = setKind;
		root.pgAppAccess.refreshAll = function () { pickers().forEach(refresh); rateNotes(); };
		document.addEventListener('input', rateNotes);
		document.addEventListener('change', rateNotes);
		rateNotes();
		document.addEventListener('click', later, true);
		document.addEventListener('keyup', later, true);
		document.addEventListener('pg-set-later', pickers);
		document.addEventListener('click', function (e) {
			var button = e.target.closest ? e.target.closest('[data-pick-reset]') : null;
			var drawer = button ? document.getElementById(button.getAttribute('data-pick-reset')) : null;
			if (drawer) {
				drawer.querySelectorAll('[data-pg-app-access]').forEach(reset);
				drawer.querySelectorAll('input[type="checkbox"][name]').forEach(function (input) { input.checked = input.defaultChecked; });
			}
		});
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', start);
	} else {
		start();
	}
})(typeof window !== 'undefined' ? window : globalThis);
