/**
 * Pinegrap - Enterprise Website Platform
 *
 * Marketplace products (marketplace_products.php): reading the store's
 * catalogue from the marketplace a stretch at a time, the steps on each row
 * (accept, pick another product, not sold here, remove a match, undo), the
 * picture grid that picks a shop product, and accepting many at once. In the
 * shop view: matching a product under its own code or a typed one, sending
 * it now, removing its match, and the same for the ticked ones. In the
 * listings view: finding a category by words of its path and filing one or
 * many articles under it, answering what the category asks, and listing.
 *
 * Every step is a POST to the screen, answered in JSON. A row step answers the
 * row drawn again in its new state; it stays where it is, so the operator sees
 * what happened and can undo it, and the filters' counts move with it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */
(function () {
    'use strict';

    var config = window.mpProducts;

    if (!config) {
        return;
    }

    var labels = config.labels || {};

    function label(key, vars) {
        var text = labels[key] || key;

        (vars || []).forEach(function (value, index) {
            text = text.split('{var:' + (index + 1) + '}').join(String(value));
        });

        return text;
    }

    function number(value) {
        try {
            return new Intl.NumberFormat(document.documentElement.lang || undefined).format(value);
        } catch (e) {
            return String(value);
        }
    }

    // One step. Resolves with the decoded answer; an answer that is not JSON
    // (the login page after the session ended) is told as such.
    function post(action, data) {
        var body = new FormData();

        body.append('mp_action', action);
        body.append('account', config.account);

        Object.keys(data || {}).forEach(function (key) {
            var value = data[key];

            if (Array.isArray(value)) {
                value.forEach(function (item) { body.append(key + '[]', item); });
            } else {
                body.append(key, value);
            }
        });

        // Read as it leaves: the page's keeper (pg_token_retry.js) renews a
        // token that ran out while the screen was left open and sends again.
        return window.pgPanelToken.ask(function () {
            body.set('token', window.software_token);

            return fetch(config.url, { method: 'POST', body: body, credentials: 'same-origin' })
                .then(function (response) {
                    return response.text().then(function (text) {
                        try {
                            return JSON.parse(text);
                        } catch (e) {
                            return { ok: false, error: label('session') };
                        }
                    });
                }, function () {
                    return { ok: false, error: label('failed') };
                });
        });
    }

    function flash(message, kind) {
        var host = document.getElementById('mpp-flash');

        if (!host) {
            return;
        }

        var alert = document.createElement('div');

        alert.className = 'alert theme-' + (kind || 'info') + ' pg-alert-dismissible fade show';
        alert.setAttribute('role', kind === 'danger' ? 'alert' : 'status');
        alert.textContent = message;

        var close = document.createElement('button');

        close.type = 'button';
        close.className = 'btn-close';
        close.setAttribute('aria-label', label('close'));
        close.addEventListener('click', function () { alert.remove(); });

        alert.appendChild(close);
        host.innerHTML = '';
        host.appendChild(alert);
    }

    // A message for the page a reload is about to draw (accepting many
    // reloads the list), shown there once. Without storage it is lost, as
    // before.
    function keepFlash(message, kind) {
        if (!message) {
            return;
        }

        try {
            window.sessionStorage.setItem('mpp-flash', JSON.stringify({ message: message, kind: kind }));
        } catch (e) {
            // Storage refused: the reload simply shows no message.
        }
    }

    try {
        var kept = JSON.parse(window.sessionStorage.getItem('mpp-flash') || 'null');

        window.sessionStorage.removeItem('mpp-flash');

        if (kept && kept.message) {
            flash(String(kept.message), kept.kind === 'warning' ? 'warning' : 'success');
        }
    } catch (e) {
        // Storage refused or a stored value that is not ours: nothing to show.
    }

    function setCounts(counts) {
        if (!counts) {
            return;
        }

        document.querySelectorAll('[data-mp-count]').forEach(function (el) {
            var key = el.getAttribute('data-mp-count');

            if (Object.prototype.hasOwnProperty.call(counts, key)) {
                el.textContent = number(counts[key]);
            }
        });

        var sure = document.getElementById('mpp-accept-sure');

        if (sure) {
            sure.classList.toggle('d-none', !counts.sure);
        }

        // Send all has something to send only while a product is matched.
        var sendAll = document.querySelector('[data-mp-bulk="shop_send_all"]');

        if (sendAll && Object.prototype.hasOwnProperty.call(counts, 'matched')) {
            sendAll.disabled = !counts.matched;
        }

        // The matched share in the catalogue and shop views, the ready share
        // in the Listings view, whose answer has no matched count.
        if (counts.all && Object.prototype.hasOwnProperty.call(counts, 'matched')) {
            setMeter(Math.round(100 * counts.matched / counts.all), label('matched'));
        } else if (counts.all && Object.prototype.hasOwnProperty.call(counts, 'ready')) {
            setMeter(Math.round(100 * counts.ready / counts.all), label('ready'));
        }
    }

    // The meter shows either the matched share or, while a read runs, the
    // read share; the value and name it reads always follow the width.
    function setMeter(value, name) {
        var meter = document.getElementById('mpp-meter');

        if (!meter) {
            return;
        }

        meter.querySelector('i').style.width = value + '%';
        meter.setAttribute('aria-valuenow', value);
        meter.setAttribute('aria-label', name);
    }

    /* ------------------------------------------------------------- the read */

    var readButton = document.getElementById('mpp-read');

    // Where a read that stopped goes on from: the page to ask for, the read's
    // start and how many rows it had stored. Null starts a new read.
    var resume = null;

    // The progress line is a status region, so it changes only at steps
    // (every 10% of the read or 10 seconds), not on every page.
    var announced = { share: 0, time: 0 };

    function announceProgress(read, total) {
        var text = document.getElementById('mpp-progress-text');
        var share = Math.round(100 * read / total);
        var now = Date.now();

        if (!text || !(share - announced.share >= 10 || now - announced.time >= 10000)) {
            return;
        }

        announced = { share: share, time: now };
        text.textContent = label('read_progress', [number(read), number(total)]);
    }

    function readFrom(page, run, readSoFar) {
        var meter = document.getElementById('mpp-meter');
        var text = document.getElementById('mpp-progress-text');

        readButton.disabled = true;

        if (meter) {
            meter.classList.add('busy');
        }

        if (text && !readSoFar) {
            text.textContent = label('reading');
            announced = { share: 0, time: Date.now() };
        }

        post('read', { page: page, run: run }).then(function (answer) {
            if (!answer.ok) {
                readButton.disabled = false;
                readButton.textContent = label('continue');
                resume = { page: (answer.next !== undefined) ? answer.next : page, run: answer.run || run, read: readSoFar };

                if (meter) {
                    meter.classList.remove('busy');
                }

                flash(label('read_failed', [answer.error || label('failed')]), 'danger');

                return;
            }

            var read = readSoFar + (answer.read || 0);
            var total = Math.max(answer.total || 0, read);

            if (total) {
                setMeter(Math.min(100, Math.round(100 * read / total)), label('reading_meter'));
                announceProgress(read, total);
            }

            if (answer.done) {
                if (text) {
                    text.textContent = label('read_done', [number(answer.total || read), number(answer.suggested || 0), number(answer.sure || 0)]);
                }

                window.location.href = config.url + '?account=' + encodeURIComponent(config.account);

                return;
            }

            readFrom(answer.next, answer.run, read);
        });
    }

    if (readButton) {
        readButton.addEventListener('click', function () {
            var from = resume || { page: 0, run: 0, read: 0 };

            resume = null;
            readFrom(from.page, from.run, from.read);
        });
    }

    /* ------------------------------------------------------------- the rows */

    var list = document.getElementById('mpp-list');

    // The control in a row that takes the focus: the given action when the
    // row still has it enabled, else its first action, else its tick box.
    function rowFocusTarget(row, act) {
        var pick = function (selector) {
            var el = row.querySelector(selector);

            return (el && !el.disabled) ? el : null;
        };

        return (act && pick('[data-mp-act="' + act + '"]')) || pick('[data-mp-act]') || pick('[data-mp-select]');
    }

    function focusRow(row, act) {
        var target = row ? rowFocusTarget(row, act) : null;

        if (target) {
            target.focus();
        }
    }

    // A redrawn row replaces the old one, and the focused control goes with
    // it: the same action in the fresh row takes the focus (act, when given,
    // instead), so a keyboard user is not dropped to the top of the page. A
    // row taken out of the view hands the focus to its neighbour.
    function replaceRow(row, html, act) {
        var active = document.activeElement;
        var focused = !!active && row.contains(active);

        if (focused && !act && active.hasAttribute('data-mp-act')) {
            act = active.getAttribute('data-mp-act');
        }

        if (!html) {
            var next = row.nextElementSibling || row.previousElementSibling;

            row.remove();

            if (focused && next && next.hasAttribute('data-mp-row')) {
                focusRow(next);
            }

            return null;
        }

        var holder = document.createElement('div');

        holder.innerHTML = html;

        var fresh = holder.firstElementChild;

        row.replaceWith(fresh);

        if (focused) {
            focusRow(fresh, act);
        }

        return fresh;
    }

    function rowStep(row, action, data) {
        row.classList.add('is-busy');

        return post(action, Object.assign({ id: row.getAttribute('data-mp-row') }, data || {})).then(function (answer) {
            row.classList.remove('is-busy');

            if (answer.html) {
                row = replaceRow(row, answer.html);
            }

            setCounts(answer.counts);

            if (!answer.ok) {
                flash(answer.error || label('failed'), 'warning');
            }

            updateBulk();

            return answer;
        });
    }

    if (list) {
        list.addEventListener('click', function (event) {
            var button = event.target.closest('[data-mp-act]');

            if (!button || !list.contains(button)) {
                return;
            }

            var row = button.closest('[data-mp-row]');
            var act = button.getAttribute('data-mp-act');

            if (row.hasAttribute('data-mp-article')) {
                listAct(act, [row.getAttribute('data-mp-row')], button);
            } else if (row.hasAttribute('data-mp-shop')) {
                if (act === 'code') {
                    editCode(row);
                } else if (act === 'shop_pricing') {
                    pricingStep(row, button);
                } else if (act === 'shop_remove') {
                    if (window.confirm(label('confirm_remove', ['1']))) {
                        shopStep(act, [row.getAttribute('data-mp-row')], button);
                    }
                } else {
                    shopStep(act, [row.getAttribute('data-mp-row')], button);
                }
            } else if (act === 'accept') {
                rowStep(row, 'accept', { product_id: button.getAttribute('data-mp-product') });
            } else if (act === 'pick') {
                openPicker(row);
            } else if ((act === 'dismiss') || (act === 'restore') || (act === 'unmatch')) {
                rowStep(row, act);
            }
        });

        // Return in the own price box presses the row's Save.
        list.addEventListener('keydown', function (event) {
            if ((event.key === 'Enter') && event.target.matches('[data-mp-own-price]')) {
                var row = event.target.closest('[data-mp-row]');
                var save = row && row.querySelector('[data-mp-act="shop_pricing"]');

                event.preventDefault();

                if (save && !save.disabled) {
                    pricingStep(row, save);
                }
            }
        });

        list.addEventListener('change', function (event) {
            if (event.target.matches('[data-mp-select]')) {
                updateBulk();
            }
        });
    }

    /* ----------------------------------------------------------- many at once */

    var bulk = document.getElementById('mpp-bulk');
    var selectAll = document.getElementById('mpp-select-all');

    function selected() {
        return Array.prototype.map.call(
            document.querySelectorAll('[data-mp-select]:checked'),
            function (box) { return box.getAttribute('data-mp-select'); });
    }

    // The count on load is the baseline; only a change from it is announced.
    var announcedCount = selected().length;
    var announceTimer = null;

    function updateBulk() {
        if (!bulk) {
            return;
        }

        var ids = selected();

        document.getElementById('mpp-bulk-n').textContent = number(ids.length);

        // Clear (or any step that empties the selection) hides the bar that
        // holds the focused button; hand the focus to Select all, else the
        // first row box, so the next Tab does not start at the page top.
        if (!ids.length && bulk.contains(document.activeElement)) {
            var target = selectAll || document.querySelector('[data-mp-select]');

            if (target) {
                target.focus();
            }
        }

        bulk.classList.toggle('d-none', !ids.length);

        // The bar is not a live region: say its visible count ("3 selected")
        // once the ticking settles, and only when the count changed.
        if (ids.length !== announcedCount && typeof window.pgAnnounce === 'function') {
            announcedCount = ids.length;
            window.clearTimeout(announceTimer);
            announceTimer = window.setTimeout(function () {
                window.pgAnnounce(bulk.querySelector('#mpp-bulk-n').parentNode.textContent.replace(/\s+/g, ' ').trim());
            }, 400);
        }

        if (selectAll) {
            var boxes = document.querySelectorAll('[data-mp-select]');

            selectAll.checked = boxes.length > 0 && ids.length === boxes.length;
            selectAll.indeterminate = ids.length > 0 && ids.length < boxes.length;
        }
    }

    if (selectAll) {
        selectAll.addEventListener('change', function () {
            document.querySelectorAll('[data-mp-select]').forEach(function (box) {
                box.checked = selectAll.checked;
            });
            updateBulk();
        });
    }

    function acceptMany(action, data, button) {
        button.disabled = true;

        post(action, data).then(function (answer) {
            button.disabled = false;

            if (!answer.ok) {
                flash(answer.error || label('failed'), 'danger');
                return;
            }

            setCounts(answer.counts);
            keepFlash(answer.message, answer.refused ? 'warning' : 'success');
            window.location.reload();
        });
    }

    if (bulk) {
        document.getElementById('mpp-bulk-clear').addEventListener('click', function () {
            document.querySelectorAll('[data-mp-select]').forEach(function (box) { box.checked = false; });
            updateBulk();
        });

        var bulkAccept = document.getElementById('mpp-bulk-accept');

        if (bulkAccept) {
            bulkAccept.addEventListener('click', function () {
                var ids = selected();

                if (ids.length) {
                    acceptMany('accept_many', { ids: ids }, this);
                }
            });
        }
    }

    /* -------------------------------------------------------- the shop view */

    // One step on some products of the shop view (none for "send all"). The
    // rows it changed come back drawn again and take their old places.
    function shopStep(action, ids, button, extra) {
        if (button) {
            button.disabled = true;
        }

        ids.forEach(function (id) {
            var row = list && list.querySelector('[data-mp-row="' + id + '"]');

            if (row) {
                row.classList.add('is-busy');
            }
        });

        return post(action, Object.assign({ ids: ids }, extra || {})).then(function (answer) {
            if (button) {
                button.disabled = false;
            }

            // A redrawn row keeps its tick, so the next step can take the same
            // products (match them, then send them).
            Object.keys(answer.rows || {}).forEach(function (id) {
                var row = list && list.querySelector('[data-mp-row="' + id + '"]');

                if (row) {
                    var box = row.querySelector('[data-mp-select]');
                    var ticked = box ? box.checked : false;
                    var fresh = replaceRow(row, answer.rows[id]);
                    var freshBox = fresh ? fresh.querySelector('[data-mp-select]') : null;

                    if (freshBox) {
                        freshBox.checked = ticked;
                    }
                }
            });

            if (list) {
                list.querySelectorAll('.is-busy').forEach(function (row) { row.classList.remove('is-busy'); });
            }

            setCounts(answer.counts);
            updateBulk();

            // A partly done step (some matched, some refused) tells both.
            if (answer.error) {
                flash(answer.message ? answer.message + ' ' + answer.error : answer.error, 'warning');
            } else if (answer.message) {
                flash(answer.message, 'success');
            }

            return answer;
        });
    }

    // A row's own price and strategy. A refused one leaves the row as typed
    // and says why; a saved one redraws it with the price it now goes out at.
    function pricingStep(row, button) {
        var own = row.querySelector('[data-mp-own-price]');
        var strategy = row.querySelector('[data-mp-strategy]');
        var id = row.getAttribute('data-mp-row');

        return shopStep('shop_pricing', [id], button, {
            id: id,
            own_price: own ? own.value.trim() : '',
            strategy: strategy ? strategy.value : '0'
        }).then(function (answer) {
            if (!answer.ok && own && own.isConnected) {
                own.focus();
            }
        });
    }

    document.querySelectorAll('[data-mp-bulk]').forEach(function (button) {
        button.addEventListener('click', function () {
            var action = button.getAttribute('data-mp-bulk');
            var ids = (action === 'shop_send_all') ? [] : selected();

            if ((action !== 'shop_send_all') && !ids.length) {
                return;
            }

            if (action.indexOf('list_') === 0) {
                listAct(action, ids, button);
                return;
            }

            if ((action === 'shop_remove') && !window.confirm(label('confirm_remove', [number(ids.length)]))) {
                return;
            }

            shopStep(action, ids, button);
        });
    });

    // The code a product is sent to, typed in its own row: empty means its
    // own code (data-mp-own), which the hint under the box names.
    function editCode(row) {
        var cell = row.querySelector('.mpp-side.shop');

        if (!cell || cell.querySelector('.mpp-code-edit')) {
            return;
        }

        var before = cell.innerHTML;
        var form = element('form', 'mpp-code-edit');
        var input = element('input', 'form-control form-control-sm');
        var save = element('button', 'pg-button pg-button-quiet pg-button-sm', label('save'));
        var cancel = element('button', 'pg-button pg-button-ghost pg-button-sm', label('cancel'));

        input.type = 'text';
        input.maxLength = 255;
        input.value = row.getAttribute('data-mp-code') || '';
        input.setAttribute('aria-label', label('code'));
        input.placeholder = label('code');
        save.type = 'submit';
        cancel.type = 'button';

        form.appendChild(input);
        form.appendChild(save);
        form.appendChild(cancel);

        if (row.getAttribute('data-mp-own')) {
            form.appendChild(element('small', '', label('code_hint', [row.getAttribute('data-mp-own')])));
        }

        cell.innerHTML = '';
        cell.appendChild(form);
        input.focus();

        cancel.addEventListener('click', function () {
            cell.innerHTML = before;
            focusRow(row, 'code');
        });

        form.addEventListener('submit', function (event) {
            var id = row.getAttribute('data-mp-row');

            event.preventDefault();
            save.disabled = true;

            post('shop_code', { id: id, code: input.value.trim() }).then(function (answer) {
                save.disabled = false;

                if (!answer.ok) {
                    flash(answer.error || label('failed'), 'warning');
                    input.focus();
                    return;
                }

                if (answer.rows && answer.rows[id]) {
                    replaceRow(row, answer.rows[id], 'code');
                }

                setCounts(answer.counts);
            });
        });
    }

    var acceptSure = document.getElementById('mpp-accept-sure');

    if (acceptSure) {
        acceptSure.addEventListener('click', function () {
            var count = (acceptSure.querySelector('[data-mp-count]') || {}).textContent || '';

            if (window.confirm(label('confirm_sure', [count]))) {
                acceptMany('accept_sure', {}, acceptSure);
            }
        });
    }

    /* ------------------------------------------------------------ the picker */

    var picker = null;

    function element(tag, className, text) {
        var el = document.createElement(tag);

        if (className) {
            el.className = className;
        }

        if (text !== undefined) {
            el.textContent = text;
        }

        return el;
    }

    function picture(src) {
        if (!src) {
            var none = element('span', 'mpp-img mpp-noimg');
            none.appendChild(element('i', 'bi bi-image'));
            return none;
        }

        var img = element('img', 'mpp-img');

        img.src = src;
        img.alt = '';
        img.loading = 'lazy';

        return img;
    }

    function buildPicker() {
        var built = pgUI.dialog.build({
            id: 'mpp-picker',
            title: label('pick_title'),
            size: 'xl',
            scrollable: true,
            closeLabel: label('close')
        });

        var head = element('div', 'mpp-pick-head');
        var search = element('input', 'form-control');

        search.type = 'search';
        search.placeholder = label('search');
        search.setAttribute('aria-label', label('search'));

        var caption = element('div', 'small fg-secondary mt-5');
        var grid = element('div', 'mpp-pick-grid');

        // Loading, the result title, Nothing found and errors are read out.
        caption.setAttribute('role', 'status');
        caption.setAttribute('aria-live', 'polite');

        built.body.appendChild(head);
        built.body.appendChild(search);
        built.body.appendChild(caption);
        built.body.appendChild(grid);

        document.body.appendChild(built.root);

        var timer = null;

        search.addEventListener('input', function () {
            clearTimeout(timer);
            timer = setTimeout(function () {
                var q = search.value.trim();

                if (q === '') {
                    loadSimilar();
                } else {
                    load('search', { q: q }, label('results'));
                }
            }, 300);
        });

        search.addEventListener('keydown', function (event) {
            if (event.key === 'Enter') {
                event.preventDefault();
            }
        });

        picker = { root: built.root, head: head, search: search, caption: caption, grid: grid, row: null, request: 0 };

        return picker;
    }

    function load(action, data, title) {
        var request = ++picker.request;

        picker.caption.textContent = label('loading');
        picker.grid.innerHTML = '';

        post(action, data).then(function (answer) {
            if (request !== picker.request) {
                return;
            }

            picker.caption.textContent = title;

            if (!answer.ok) {
                picker.caption.textContent = answer.error || label('failed');
                return;
            }

            if (!answer.products.length) {
                picker.caption.textContent = label('nothing');
                return;
            }

            answer.products.forEach(function (product) {
                picker.grid.appendChild(card(product));
            });
        });
    }

    function loadSimilar() {
        load('similar', { id: picker.row.getAttribute('data-mp-row') }, label('similar'));
    }

    function card(product) {
        var button = element('button', 'mpp-pick hover-lift');

        button.type = 'button';

        button.appendChild(picture(product.image));
        button.appendChild(element('div', 'mpp-title', product.title || product.code));

        var meta = element('div', 'mpp-meta');

        meta.appendChild(element('code', '', product.code));
        meta.appendChild(element('span', '', product.price));
        meta.appendChild(element('span', '', product.stock));

        if (!product.enabled) {
            meta.appendChild(element('span', 'fg-warning', label('disabled')));
        }

        button.appendChild(meta);

        if (product.matched) {
            button.disabled = true;
            button.appendChild(element('div', 'small fg-secondary', label('matched_to', [product.matched])));
        }

        button.addEventListener('click', function () {
            var row = picker.row;
            var id = row.getAttribute('data-mp-row');

            button.disabled = true;

            rowStep(row, 'accept', { product_id: product.id }).then(function (answer) {
                button.disabled = false;

                // Every answer draws the row again, a refusal too: the picker
                // follows the fresh row, or the next pick would go to a row
                // no longer on the page.
                picker.row = (list && list.querySelector('[data-mp-row="' + id + '"]')) || row;

                // The page's message area lies behind the open dialog.
                if (!answer.ok) {
                    picker.caption.textContent = answer.error || label('failed');
                }

                if (answer.ok) {
                    // The opener row was redrawn, so the dialog has nothing to
                    // give the focus back to: the fresh row takes it.
                    Promise.resolve(pgUI.dialog.hide(picker.root)).then(function () {
                        focusRow(list && list.querySelector('[data-mp-row="' + id + '"]'));
                    });
                }
            });
        });

        return button;
    }

    function openPicker(row) {
        if (!window.pgUI) {
            return;
        }

        if (!picker) {
            buildPicker();
        }

        picker.row = row;
        picker.search.value = '';

        // What is being matched, at the top: their picture, title and code.
        picker.head.innerHTML = '';

        var image = picture(row.getAttribute('data-mp-image'));

        if (image.tagName === 'IMG') {
            image.referrerPolicy = 'no-referrer';
        }

        var text = element('div', 'mpp-text');

        text.appendChild(element('div', 'mpp-origin', config.provider));
        text.appendChild(element('div', 'mpp-title', row.getAttribute('data-mp-title')));
        text.appendChild(element('code', 'small', row.getAttribute('data-mp-code')));

        picker.head.appendChild(image);
        picker.head.appendChild(text);

        loadSimilar();

        pgUI.dialog.show(picker.root).then(function () {
            picker.search.focus();
        });
    }

    /* -------------------------------------------------------- the listings */

    // A step on some articles: pick their category, answer one's attributes,
    // or queue them for listing.
    function listAct(act, ids, button) {
        if (act === 'list_pick') {
            openCategories(ids);
        } else if (act === 'list_form') {
            openForm(ids[0]);
        } else if ((act === 'list_now') && ((ids.length === 1) || window.confirm(label('confirm_list', [number(ids.length)])))) {
            shopStep('list_now', ids, button);
        }
    }

    var fetchButton = document.getElementById('mpa-fetch');

    if (fetchButton) {
        fetchButton.addEventListener('click', function () {
            fetchButton.disabled = true;
            flash(label('fetching'), 'info');

            post('list_fetch_categories').then(function (answer) {
                fetchButton.disabled = false;

                if (!answer.ok) {
                    flash(answer.error || label('failed'), 'danger');
                    return;
                }

                window.location.reload();
            });
        });
    }

    // The category search: any words of the path, the deepest categories
    // only; a click files every article it was opened for.
    var categories = null;

    function buildCategories() {
        var built = pgUI.dialog.build({
            id: 'mpa-categories',
            title: label('category_title'),
            size: 'lg',
            scrollable: true,
            footer: false,
            closeLabel: label('close')
        });

        var caption = element('div', 'small fg-secondary mb-3');
        var search = element('input', 'form-control');
        var hint = element('div', 'form-text', label('category_hint'));
        var status = element('div', 'small fg-secondary');
        var results = element('div', 'mpa-results');

        // Loading, Nothing found and errors are read out.
        status.setAttribute('role', 'status');
        status.setAttribute('aria-live', 'polite');

        search.type = 'search';
        search.placeholder = label('category_search');
        search.setAttribute('aria-label', label('category_search'));

        built.body.appendChild(caption);
        built.body.appendChild(search);
        built.body.appendChild(hint);
        built.body.appendChild(status);
        built.body.appendChild(results);
        document.body.appendChild(built.root);

        var timer = null;

        search.addEventListener('input', function () {
            clearTimeout(timer);
            timer = setTimeout(findCategories, 300);
        });

        search.addEventListener('keydown', function (event) {
            if (event.key === 'Enter') {
                event.preventDefault();
            }
        });

        categories = { root: built.root, caption: caption, search: search, status: status, results: results, ids: [], request: 0 };
    }

    function findCategories() {
        var q = categories.search.value.trim();
        var request = ++categories.request;

        categories.results.innerHTML = '';
        categories.status.textContent = '';

        if (q === '') {
            return;
        }

        categories.status.textContent = label('loading');

        post('list_categories', { q: q }).then(function (answer) {
            if (request !== categories.request) {
                return;
            }

            categories.results.innerHTML = '';
            categories.status.textContent = '';

            if (!answer.ok || !answer.categories.length) {
                categories.status.textContent = answer.ok ? label('nothing') : (answer.error || label('failed'));
                return;
            }

            answer.categories.forEach(function (category) {
                var button = element('button', 'mpa-result');

                button.type = 'button';
                button.appendChild(element('b', '', category.name));

                if (category.parents) {
                    button.appendChild(element('small', '', category.parents));
                }

                button.addEventListener('click', function () {
                    chooseCategory(category.id, button);
                });

                categories.results.appendChild(button);
            });
        });
    }

    function chooseCategory(id, button) {
        var ids = categories.ids;

        button.disabled = true;

        shopStep('list_category', ids, null, { category: id }).then(function (answer) {
            button.disabled = false;

            if (answer.rows && Object.keys(answer.rows).length) {
                // One article whose category asks for something goes on to
                // its answers, once this dialog has closed: until then a
                // Bootstrap 6 dialog keeps the page inert.
                Promise.resolve(pgUI.dialog.hide(categories.root)).then(function () {
                    if (answer.ask) {
                        openForm(ids[0]);
                    }
                });
            } else if (!answer.ok) {
                // Nothing was filed and the dialog stays open over the page's
                // message area, so the reason is told in the dialog.
                categories.status.textContent = answer.error || label('failed');
            }
        });
    }

    function openCategories(ids) {
        if (!window.pgUI || !ids.length) {
            return;
        }

        if (!categories) {
            buildCategories();
        }

        var row = (ids.length === 1) && list ? list.querySelector('[data-mp-row="' + ids[0] + '"]') : null;

        categories.ids = ids;
        categories.caption.textContent = row ? row.getAttribute('data-mp-title') : label('category_for', [number(ids.length)]);
        categories.results.innerHTML = '';
        categories.status.textContent = '';

        pgUI.dialog.show(categories.root).then(function () {
            categories.search.focus();
            categories.search.select();
        });
    }

    // An article's answers, drawn by the screen: the required ones first, the
    // optional ones folded.
    var answers = null;

    function buildForm() {
        var built = pgUI.dialog.build({
            id: 'mpa-attributes',
            title: label('attributes'),
            size: 'lg',
            scrollable: true,
            closeLabel: label('close')
        });

        var cancel = element('button', 'pg-button pg-button-ghost', label('cancel'));
        var save = element('button', 'pg-button pg-button-fill', label('save'));

        cancel.type = 'button';
        save.type = 'button';

        built.footer.appendChild(cancel);
        built.footer.appendChild(save);
        document.body.appendChild(built.root);

        cancel.addEventListener('click', function () {
            pgUI.dialog.hide(built.root);
        });

        save.addEventListener('click', function () {
            var form = built.body.querySelector('[data-mp-form]');

            if (!form) {
                pgUI.dialog.hide(built.root);
                return;
            }

            var data = { id: answers.id };

            new FormData(form).forEach(function (value, key) {
                data[key] = value;
            });

            save.disabled = true;

            shopStep('list_attributes', [answers.id], null, data).then(function (answer) {
                var old = built.body.querySelector('[data-mp-form-error]');

                save.disabled = false;

                if (old) {
                    old.remove();
                }

                if (answer.ok) {
                    pgUI.dialog.hide(built.root);
                    return;
                }

                // The page's message area lies behind the open dialog, so the
                // reason is told above the form.
                var note = element('div', 'alert theme-warning mb-3', answer.error || label('failed'));

                note.setAttribute('role', 'alert');
                note.setAttribute('data-mp-form-error', '');
                built.body.insertBefore(note, built.body.firstChild);
            });
        });

        // Enter in a field saves rather than sending the form to the page.
        built.body.addEventListener('submit', function (event) {
            event.preventDefault();

            if (!save.disabled) {
                save.click();
            }
        });

        answers = { root: built.root, title: built.title, body: built.body, save: save, id: 0 };
    }

    function openForm(id) {
        if (!window.pgUI || !id) {
            return;
        }

        if (!answers) {
            buildForm();
        }

        var row = list ? list.querySelector('[data-mp-row="' + id + '"]') : null;

        answers.id = id;
        answers.title.textContent = label('attributes') + (row ? ' · ' + row.getAttribute('data-mp-title') : '');
        answers.body.innerHTML = '';
        answers.body.appendChild(element('div', 'small fg-secondary', label('loading')));
        answers.save.disabled = true;

        pgUI.dialog.show(answers.root);

        post('list_form', { id: id }).then(function (answer) {
            if (answers.id !== id) {
                return;
            }

            answers.body.innerHTML = '';

            if (!answer.ok) {
                answers.body.appendChild(element('div', 'alert theme-warning mb-0', answer.error || label('failed')));
                return;
            }

            // Markup the screen drew and escaped.
            answers.body.innerHTML = answer.html;
            answers.save.disabled = false;
        });
    }
})();
