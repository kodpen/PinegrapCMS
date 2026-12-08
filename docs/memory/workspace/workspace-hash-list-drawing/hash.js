// Builds the new # list in the page's own .ws-picker, from the look's parts: window.__hashState names the state
// (kinds | kind | words | message | none). Sample records; the classes are the product's.
(() => {
    const state = window.__hashState || 'kinds';
    const esc = s => String(s).replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
    const tile = (tone, icon) => '<span class="pg-icon-tile pg-tone-' + tone + '" aria-hidden="true"><i class="bi ' + icon + '" aria-hidden="true"></i></span>';
    const face = t => '<span class="avatar avatar-subtle theme-secondary pg-avatar-user" aria-hidden="true">' + t + '</span>';
    const mark = s => s.replace(/\[([^\]]+)\]/g, '<mark class="ws-palette-mark">$1</mark>');
    const row = (lead, label, detail, end, on) => '<button class="ws-picker-item ws-hash-row' + (on ? ' active' : '') + '" type="button" role="option">' + lead
        + '<span class="ws-picker-text"><span class="ws-picker-label">' + mark(label) + '</span><span class="ws-picker-detail">' + mark(detail) + '</span></span>'
        + (end ? '<span class="ws-hash-end">' + end + '</span>' : '') + '</button>';
    const group = (name, count, all) => '<div class="ws-picker-group" role="presentation">' + esc(name) + (count ? '<span class="pg-count">' + count + '</span>' : '')
        + (all ? '<button class="ws-hash-all" type="button">Tümünü göster<i class="bi bi-chevron-right" aria-hidden="true"></i></button>' : '') + '</div>';
    const pill = (tone, text) => '<span class="pg-pill pg-tone-' + tone + '">' + esc(text) + '</span>';
    const go = '<span class="pg-icon-button pg-icon-button-sm" title="Mesaja git" role="button"><i class="bi bi-arrow-up-right" aria-hidden="true"></i></span>';
    const keys = (extra, picked) => '<div class="ws-picker-keys"><span><kbd>↑</kbd><kbd>↓</kbd>gezin</span><span><kbd>Enter</kbd>seçin</span>'
        + (picked ? '' : '<span><kbd>Tab</kbd>türe daraltın</span>') + (extra || '') + '<span><kbd>Esc</kbd>kapatın</span></div>';
    const head = (icon, name) => '<div class="ws-hash-head pg-round"><button class="pg-button pg-button-quiet pg-button-sm" type="button" title="Türü kaldır: ' + esc(name) + '"><i class="bi ' + icon + '" aria-hidden="true"></i>'
        + esc(name) + '<i class="bi bi-x-lg" aria-hidden="true"></i></button><span class="ws-hash-hint"><kbd>⌫</kbd>ile türlere dönün</span></div>';

    // The 22 kinds, Message first; a tone an area.
    const KINDS = [
        ['violet', 'bi-chat-left-text', 'Mesaj'], ['violet', 'bi-check2-square', 'Görev'], ['violet', 'bi-calendar-week', 'Plan kaydı'], ['violet', 'bi-hash', 'Kanal'],
        ['teal', 'bi-bag-check', 'Sipariş'], ['teal', 'bi-tag', 'Teklif'], ['teal', 'bi-cart3', 'Sepet teklifi'], ['teal', 'bi-file-earmark-text', 'Satış teklifi'],
        ['amber', 'bi-box-seam', 'Ürün'], ['amber', 'bi-collection', 'Ürün Grubu'],
        ['blue', 'bi-person-vcard', 'Kişi'], ['blue', 'bi-person-badge', 'Kullanıcı'], ['blue', 'bi-building', 'Cari hesap'],
        ['rose', 'bi-receipt', 'Fatura'], ['rose', 'bi-truck', 'İrsaliye'], ['rose', 'bi-cash-coin', 'Makbuz'], ['rose', 'bi-envelope-paper', 'Gelen e-fatura'],
        ['gray', 'bi-ui-checks', 'Form'], ['gray', 'bi-file-earmark', 'Dosya'], ['gray', 'bi-window', 'Sayfa'],
        ['blue', 'bi-calendar-event', 'Takvim Etkinliği'], ['blue', 'bi-calendar-check', 'Randevu']
    ];
    const kinds = () => '<div class="ws-hash-kinds" role="group">' + KINDS.map((k, i) => '<button class="ws-hash-kind' + (i ? '' : ' active') + '" type="button" role="option">' + tile(k[0], k[1]) + '<span>' + esc(k[2]) + '</span></button>').join('') + '</div>';

    let html = '';
    if (state === 'kinds') {
        html = '<div class="ws-picker-list">' + group('Son kullanılanlar')
            + row(tile('teal', 'bi-bag-check'), 'Sipariş #1161 · KODPEN', 'Sipariş · 08.12.2026', '₺767,69' + pill('teal', 'Tamamlanmış'))
            + row(tile('amber', 'bi-box-seam'), 'Seramik Kupa (Mavi)', 'Ürün · KUP-12 · stokta 14', '₺389,00')
            + row(face('AD'), 'Ek olarak: teslimat adresimi değiştirmek istiyorum, yeni adresi yazıyorum.', 'Mesaj · <b>#120</b> · Ayşe Demir', 'Dün 05:30')
            + group('Türler') + kinds() + '</div>' + keys();
    } else if (state === 'kind') {
        html = head('bi-bag-check', 'Sipariş') + '<div class="ws-picker-list">'
            + row(tile('teal', 'bi-bag-check'), 'Sipariş #[11]61 · KODPEN', '08.12.2026 · 3 ürün', '₺767,69' + pill('teal', 'Tamamlanmış'), 1)
            + row(tile('teal', 'bi-bag-check'), 'Sipariş #[11]58 · Ayşe Demir', '07.12.2026 · 1 ürün', '₺389,00' + pill('blue', 'Kargoda'))
            + row(tile('teal', 'bi-bag-check'), 'Sipariş #[11]52 · Mert Kaya', '05.12.2026 · 40 ürün', '₺14.004,00' + pill('amber', 'Ödeme bekliyor'))
            + row(tile('teal', 'bi-bag-check'), 'Sipariş #[11]47 · Kaya Yapı Ltd.', '03.12.2026 · 12 ürün', '₺8.760,00' + pill('teal', 'Tamamlanmış'))
            + row(tile('teal', 'bi-bag-check'), 'Sipariş #[11]40 · Zeynep Arı', '01.12.2026 · 2 ürün', '₺512,00' + pill('rose', 'İptal'))
            + '</div>' + keys('', 1);
    } else if (state === 'words') {
        html = '<div class="ws-picker-list">' + group('Ürün', 7, 1)
            + row(tile('amber', 'bi-box-seam'), 'Seramik [Kupa] (Mavi)', 'KUP-12 · stokta 14', '₺389,00', 1)
            + row(tile('amber', 'bi-box-seam'), 'Seramik [Kupa] (Beyaz)', 'KUP-11 · stokta 3', '₺389,00')
            + row(tile('amber', 'bi-box-seam'), 'Termos [Kupa] 350 ml', 'KUP-20 · tükendi', '₺540,00')
            + group('Sipariş', 2)
            + row(tile('teal', 'bi-bag-check'), 'Sipariş #1161 · KODPEN', '08.12.2026 · Seramik [Kupa] (Mavi) × 3', '₺767,69' + pill('teal', 'Tamamlanmış'))
            + row(tile('teal', 'bi-bag-check'), 'Sipariş #1131 · [Kupa] Dünyası A.Ş.', '28.11.2026 · 12 ürün', '₺4.120,00' + pill('blue', 'Kargoda'))
            + group('Kişi', 1)
            + row(tile('blue', 'bi-person-vcard'), '[Kupa] Dünyası A.Ş.', 'Müşteri · İzmir · 6 sipariş', '')
            + '</div>' + keys();
    } else if (state === 'message' || state === 'message-phone') {
        const ph = state === 'message-phone';
        const end = (when, on) => (ph ? '' : when) + (on || ph ? go : '');
        const at = when => ph ? ' · ' + when : '';
        html = head('bi-chat-left-text', 'Mesaj') + '<div class="ws-picker-list">'
            + row(face('AD'), 'Ek olarak: teslimat adresimi değiştirmek istiyorum, yeni adresi yazıyorum.', '<b>#[120]</b> · Ayşe Demir' + at('Dün 05:30'), end('Dün 05:30', 1), 1)
            + row(face('MK'), 'Mert Kaya teklifi: 40 çift, yüzde 10', '<b>#[120]9</b> · Mert Kaya' + at('10:42'), end('Bugün 10:42'))
            + row(tile('violet', 'bi-bar-chart-line'), 'Oylama: Teklifi bu fiyatla gönderelim mi?', '<b>#[120]8</b> · admin' + at('10:40'), end('Bugün 10:40'))
            + row(tile('gray', 'bi-file-earmark'), 'fiyat-listesi.pdf', '<b>#[120]7</b> · Ayşe Demir' + at('10:21'), end('Bugün 10:21'))
            + row(face('AD'), 'Görev açtım.', '<b>#[120]6</b> · admin' + at('09:58'), end('Bugün 09:58'))
            + '</div>' + keys('<span><kbd>Shift</kbd><kbd>Enter</kbd>mesaja gidin</span>', 1);
    }
    if (state === 'none') { return 'none'; }
    let p = document.querySelector('.ws-picker');
    const comp = document.querySelector('.ws-composer');
    if (!p) { p = document.createElement('div'); p.className = 'ws-picker'; p.setAttribute('role', 'listbox'); comp.parentNode.appendChild(p); }
    p.classList.add('ws-hash');
    p.style.cssText = '';
    p.innerHTML = html;
    const r = p.getBoundingClientRect(), c = comp.getBoundingClientRect();
    return { parent: p.parentNode.className, picker: [Math.round(r.left), Math.round(r.top), Math.round(r.width), Math.round(r.height)], composer: [Math.round(c.left), Math.round(c.top), Math.round(c.width), Math.round(c.height)] };
})()
