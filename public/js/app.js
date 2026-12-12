/* Catlyn AI Assistant screen. Plain JS, no build step, nothing inline so the page CSP stays strict. */
(function () {
    'use strict';

    var cfg = JSON.parse(document.getElementById('cai-config').textContent || '{}');
    var main = document.getElementById('cai-main');
    var statusBox = document.getElementById('cai-status');
    var toasts = document.getElementById('cai-toasts');
    var HISTORY_KEY = 'catlyn-ai-assistant:chat';

    var state = { view: 'chat', meta: null, chat: loadChat(), busy: false };

    // ---- small helpers -------------------------------------------------

    function h(tag, attrs) {
        var el = document.createElement(tag);
        if (attrs) {
            Object.keys(attrs).forEach(function (k) {
                var v = attrs[k];
                if (v === null || v === undefined || v === false) return;
                if (k === 'class') el.className = v;
                else if (k === 'text') el.textContent = v;
                else if (k.slice(0, 2) === 'on') el.addEventListener(k.slice(2), v);
                else if (v === true) el.setAttribute(k, '');
                else el.setAttribute(k, v);
            });
        }
        for (var i = 2; i < arguments.length; i++) append(el, arguments[i]);
        return el;
    }

    function append(el, child) {
        if (child === null || child === undefined || child === false) return;
        if (Array.isArray(child)) { child.forEach(function (c) { append(el, c); }); return; }
        el.appendChild(child instanceof Node ? child : document.createTextNode(String(child)));
    }

    function icon(name) {
        return h('span', { class: 'cai-icon cai-icon--' + name, 'aria-hidden': 'true' });
    }

    function clear(el) { while (el.firstChild) el.removeChild(el.firstChild); }

    function toast(message, isError) {
        var t = h('div', { class: 'cai-toast' + (isError ? ' cai-toast--error' : ''), role: isError ? 'alert' : 'status' },
            icon(isError ? 'triangle-alert' : 'circle-check'), h('span', { text: message }));
        toasts.appendChild(t);
        setTimeout(function () { t.remove(); }, isError ? 7000 : 4000);
    }

    function api(method, path, body) {
        var headers = { Accept: 'application/json', 'X-Catlyn-Csrf': cfg.csrf || '' };
        if (cfg.adminCsrf) headers['X-catlyn-csrf-token'] = cfg.adminCsrf;
        if (body !== undefined) headers['Content-Type'] = 'application/json';
        return fetch(cfg.api + path, {
            method: method,
            headers: headers,
            credentials: 'same-origin',
            body: body !== undefined ? JSON.stringify(body) : undefined
        }).then(function (res) {
            return res.text().then(function (txt) {
                var data = {};
                try { data = txt ? JSON.parse(txt) : {}; } catch (e) { data = { message: 'Catlyn sent an answer this page could not read.' }; }
                if (!res.ok) {
                    var err = new Error(data.message || ('Request failed (' + res.status + ').'));
                    err.status = res.status;
                    err.errors = data.errors || {};
                    throw err;
                }
                return data;
            });
        });
    }

    function fmtValue(v) {
        if (v === null || v === undefined || v === '') return '—';
        if (typeof v === 'boolean') return v ? 'Yes' : 'No';
        if (Array.isArray(v)) return v.map(fmtValue).join(', ');
        if (typeof v === 'object') {
            if ('value' in v && 'unit' in v) return v.value + ' ' + (v.unit || '');
            return JSON.stringify(v);
        }
        return String(v);
    }

    function fmtDate(s) {
        if (!s) return '';
        var d = new Date(String(s).replace(' ', 'T'));
        return isNaN(d) ? String(s) : d.toLocaleString();
    }

    function num(n) { return Number(n || 0).toLocaleString(); }

    // Very small markdown: paragraphs, - and 1. lists, **bold**, `code`.
    function markdown(text) {
        var root = h('div', { class: 'cai-msg__text' });
        var list = null;
        String(text || '').split(/\n/).forEach(function (line) {
            var m = line.match(/^\s*(?:[-*]|(\d+)[.)])\s+(.*)$/);
            if (m) {
                var tag = m[1] ? 'ol' : 'ul';
                if (!list || list.tagName.toLowerCase() !== tag) { list = h(tag); root.appendChild(list); }
                list.appendChild(inline(h('li'), m[2]));
                return;
            }
            list = null;
            if (line.trim() === '') return;
            root.appendChild(inline(h('p'), line));
        });
        return root;
    }

    function inline(el, text) {
        String(text).split(/(\*\*[^*]+\*\*|`[^`]+`)/).forEach(function (part) {
            if (/^\*\*[^*]+\*\*$/.test(part)) el.appendChild(h('strong', { text: part.slice(2, -2) }));
            else if (/^`[^`]+`$/.test(part)) el.appendChild(h('code', { text: part.slice(1, -1) }));
            else if (part) el.appendChild(document.createTextNode(part));
        });
        return el;
    }

    // ---- shell -----------------------------------------------------------

    var tabs = Array.prototype.slice.call(document.querySelectorAll('.cai-tab'));
    tabs.forEach(function (tab) {
        tab.addEventListener('click', function () { show(tab.getAttribute('data-view')); });
    });

    function show(view) {
        state.view = view;
        tabs.forEach(function (t) { t.setAttribute('aria-selected', t.getAttribute('data-view') === view ? 'true' : 'false'); });
        clear(main);
        main.setAttribute('aria-busy', 'false');
        ({ chat: renderChat, permissions: renderPermissions, activity: renderActivity, setup: renderSetup }[view] || renderChat)();
    }

    function renderStatus() {
        clear(statusBox);
        var m = state.meta;
        if (!m) return;
        if (!m.configured) statusBox.appendChild(h('span', { class: 'cai-badge cai-badge--amber' }, icon('key-round'), 'Not set up'));
        else if (!m.enabled) statusBox.appendChild(h('span', { class: 'cai-badge cai-badge--red' }, icon('lock'), 'Switched off'));
        else statusBox.appendChild(h('span', { class: 'cai-badge cai-badge--green' }, icon('circle-check'), 'On'));
        if (m.model) statusBox.appendChild(h('span', { class: 'cai-badge' }, m.model));
    }

    function loading(text) {
        return h('div', { class: 'cai-loading', role: 'status' }, h('span', { class: 'cai-spinner', 'aria-hidden': 'true' }), text || 'Loading…');
    }

    function errorBox(err) {
        return h('div', { class: 'cai-callout cai-callout--error', role: 'alert' }, icon('triangle-alert'), h('div', { text: err.message || String(err) }));
    }

    // ---- chat ------------------------------------------------------------

    function loadChat() {
        try { return JSON.parse(sessionStorage.getItem(HISTORY_KEY) || '[]'); } catch (e) { return []; }
    }

    function saveChat() {
        try { sessionStorage.setItem(HISTORY_KEY, JSON.stringify(state.chat.slice(-60))); } catch (e) { /* full or blocked */ }
    }

    var SUGGESTIONS = [
        'Find the product with GTIN 444555',
        'How many products are unpublished?',
        'Show products without a description',
        'Export all shoes as a PDF report'
    ];

    function renderChat() {
        var m = state.meta || {};
        var wrap = h('div', { class: 'cai-chat' });
        var convo = h('section', { class: 'cai-card cai-convo', 'aria-label': 'Conversation' });
        var list = h('div', { class: 'cai-messages', id: 'cai-messages', 'aria-live': 'polite' });
        var input = h('textarea', { id: 'cai-input', rows: '1', placeholder: 'Ask about your products, or paste details to create one…', 'aria-label': 'Message', maxlength: '8000' });
        var send = h('button', { type: 'submit', class: 'cai-btn cai-btn--primary', 'aria-label': 'Send' }, icon('arrow-up'));
        var form = h('form', { class: 'cai-composer' }, input, send);

        convo.appendChild(h('div', { class: 'cai-convo__head' },
            h('div', { class: 'cai-convo__name cai-grow' }, icon('sparkles'), m.assistantName || 'Catlyn Assistant'),
            h('button', { type: 'button', class: 'cai-btn cai-btn--ghost cai-btn--sm', onclick: function () {
                state.chat = []; saveChat(); show('chat');
            } }, icon('plus'), 'New chat')));
        convo.appendChild(list);

        var blocked = !m.configured || !m.enabled;
        if (blocked) {
            convo.appendChild(h('div', { class: 'cai-composer' }, h('div', { class: 'cai-callout cai-callout--warn cai-grow' }, icon('info'),
                h('div', { text: !m.configured
                    ? 'The assistant is not set up yet. ' + (cfg.canConfigure ? 'Add a model and key on the Setup tab.' : 'Ask an administrator to set it up.')
                    : 'An administrator has switched the assistant off.' }))));
        } else {
            convo.appendChild(form);
            convo.appendChild(h('div', { class: 'cai-composer__hint' }, 'Enter sends, Shift+Enter adds a line. Changes are only saved after you confirm them.'));
        }

        wrap.appendChild(convo);
        wrap.appendChild(renderSide());
        main.appendChild(wrap);

        drawMessages(list, input);

        input.addEventListener('input', function () { grow(input); });
        input.addEventListener('keydown', function (e) {
            if (e.key === 'Enter' && !e.shiftKey && !e.isComposing) { e.preventDefault(); form.requestSubmit(); }
        });
        form.addEventListener('submit', function (e) {
            e.preventDefault();
            var text = input.value.trim();
            if (!text || state.busy) return;
            input.value = '';
            grow(input);
            ask(text, list, input, send);
        });
        if (!blocked) input.focus();
    }

    function grow(input) {
        input.style.height = 'auto';
        input.style.height = Math.min(input.scrollHeight, 220) + 'px';
    }

    function drawMessages(list, input) {
        clear(list);
        if (!state.chat.length) {
            var chips = h('div', { class: 'cai-suggestions' });
            SUGGESTIONS.forEach(function (s) {
                chips.appendChild(h('button', { type: 'button', class: 'cai-chip', onclick: function () {
                    if (!input) return;
                    input.value = s; grow(input); input.focus();
                } }, s));
            });
            list.appendChild(h('div', { class: 'cai-empty' },
                h('div', { class: 'cai-empty__icon' }, icon('sparkles')),
                h('h2', { text: 'What do you need from the catalog?' }),
                h('p', { class: 'cai-muted', text: 'Search, check, create or update data in this project. Anything that changes data waits for your confirmation.' }),
                chips));
            return;
        }
        state.chat.forEach(function (msg) { list.appendChild(drawMessage(msg)); });
        list.scrollTop = list.scrollHeight;
    }

    function drawMessage(msg) {
        if (msg.role === 'user') {
            return h('div', { class: 'cai-msg cai-msg--user' }, h('div', { class: 'cai-msg__bubble', text: msg.text }));
        }
        var body = h('div', { class: 'cai-msg__body' });
        if (msg.text) body.appendChild(markdown(msg.text));
        (msg.displays || []).forEach(function (d) { body.appendChild(drawDisplay(d, msg)); });
        return h('div', { class: 'cai-msg' + (msg.error ? ' cai-msg--error' : '') },
            h('span', { class: 'cai-msg__avatar' }, icon('sparkles')), body);
    }

    function ask(text, list, input, send) {
        var history = state.chat.filter(function (m) { return !m.error && m.text; })
            .map(function (m) { return { role: m.role, text: m.text }; });
        state.chat.push({ role: 'user', text: text });
        saveChat();
        drawMessages(list, input);
        var thinking = h('div', { class: 'cai-msg' }, h('span', { class: 'cai-msg__avatar' }, icon('sparkles')),
            h('div', { class: 'cai-thinking' }, h('span', { class: 'cai-spinner', 'aria-hidden': 'true' }), 'Working on it…'));
        list.appendChild(thinking);
        list.scrollTop = list.scrollHeight;
        state.busy = true;
        send.disabled = true;

        api('POST', '/chat', { message: text, history: history }).then(function (res) {
            state.chat.push({ role: 'assistant', text: res.text, displays: res.displays || [] });
            if (state.meta) state.meta.usedToday = (state.meta.usedToday || 0) + 1;
        }).catch(function (err) {
            state.chat.push({ role: 'assistant', text: err.message, error: true });
        }).then(function () {
            state.busy = false;
            send.disabled = false;
            saveChat();
            drawMessages(list, input);
            refreshUsage();
            input.focus();
        });
    }

    function resultCard(iconName, title, extra) {
        var head = h('div', { class: 'cai-result__head' }, icon(iconName), h('span', { class: 'cai-grow', text: title }));
        append(head, extra);
        return { card: h('div', { class: 'cai-result' }, head), head: head };
    }

    function objectLink(id) {
        // Opens the object in the classic admin when the page sits inside it.
        try {
            if (window.parent && window.parent !== window && window.parent.catlyn && window.parent.catlyn.helpers && window.parent.catlyn.helpers.openObject) {
                return h('a', { href: '#', onclick: function (e) { e.preventDefault(); window.parent.catlyn.helpers.openObject(id, 'object'); } }, '#' + id);
            }
        } catch (e) { /* other origin */ }
        return h('span', { class: 'cai-table__num', text: '#' + id });
    }

    function drawDisplay(d, msg) {
        switch (d.type) {
            case 'table': return drawTable(d);
            case 'object': return drawObject(d.object || {});
            case 'assets': return drawAssets(d);
            case 'export': return drawExport(d);
            case 'pending': return drawPending(d, msg);
            case 'deleted': return drawDeleted(d);
            case 'workflow': return drawWorkflow(d);
            default: return h('div', { class: 'cai-result' }, h('div', { class: 'cai-result__body' }, h('pre', { class: 'cai-pre', text: JSON.stringify(d, null, 2) })));
        }
    }

    function drawTable(d) {
        var rows = d.rows || [];
        var cols = d.columns || [];
        var r = resultCard('search', (d.title || 'Results'), h('span', { class: 'cai-badge cai-badge--blue', text: num(d.total != null ? d.total : rows.length) + ' found' }));
        if (!rows.length) {
            r.card.appendChild(h('div', { class: 'cai-result__body cai-muted', text: 'Nothing matched.' }));
            return r.card;
        }
        var thead = h('tr', null, h('th', { text: 'ID' }), h('th', { text: 'Key' }), cols.map(function (c) { return h('th', { text: (d.labels && d.labels[c]) || c }); }), h('th', { text: 'Status' }));
        var tbody = h('tbody');
        rows.forEach(function (row) {
            var vals = row.values || {};
            tbody.appendChild(h('tr', null,
                h('td', null, objectLink(row.id)),
                h('td', null, row.key || '', row.path ? h('div', { class: 'cai-table__path', text: row.path }) : null),
                cols.map(function (c) { return h('td', { text: fmtValue(vals[c]) }); }),
                h('td', null, row.published === undefined ? '' : h('span', { class: 'cai-badge ' + (row.published ? 'cai-badge--green' : ''), text: row.published ? 'Published' : 'Draft' }))));
        });
        r.card.appendChild(h('div', { class: 'cai-table-wrap' }, h('table', { class: 'cai-table' }, h('thead', null, thead), tbody)));
        if (d.total > rows.length) r.card.appendChild(h('div', { class: 'cai-more', text: 'Showing ' + rows.length + ' of ' + num(d.total) + '. Ask for a report to get all of them.' }));
        if (d.failed && d.failed.length) r.card.appendChild(failedList(d.failed));
        return r.card;
    }

    function drawObject(o) {
        var r = resultCard('package', (o.class || 'Object') + ' ' + (o.key ? '· ' + o.key : ''), objectLink(o.id));
        var dl = h('dl', { class: 'cai-kv' });
        if (o.path) { dl.appendChild(h('dt', { text: 'Path' })); dl.appendChild(h('dd', { text: o.path })); }
        if (o.published !== undefined) { dl.appendChild(h('dt', { text: 'Status' })); dl.appendChild(h('dd', { text: o.published ? 'Published' : 'Not published' })); }
        Object.keys(o.values || {}).forEach(function (k) {
            dl.appendChild(h('dt', { text: k }));
            dl.appendChild(h('dd', { text: fmtValue(o.values[k]) }));
        });
        r.card.appendChild(h('div', { class: 'cai-result__body' }, dl));
        return r.card;
    }

    function drawAssets(d) {
        var rows = d.rows || [];
        var r = resultCard('image', 'Assets', h('span', { class: 'cai-badge cai-badge--blue', text: rows.length + ' found' }));
        var tbody = h('tbody');
        rows.forEach(function (a) {
            var name = String(a.path || '').split('/').pop();
            tbody.appendChild(h('tr', null, h('td', { class: 'cai-table__num', text: '#' + a.id }), h('td', null, name, h('div', { class: 'cai-table__path', text: a.path || '' })),
                h('td', { text: a.type + (a.width ? ' · ' + a.width + '×' + a.height : '') }), h('td', { class: 'cai-table__num', text: num(a.size_kb) + ' KB' })));
        });
        r.card.appendChild(h('div', { class: 'cai-table-wrap' }, h('table', { class: 'cai-table' },
            h('thead', null, h('tr', null, h('th', { text: 'ID' }), h('th', { text: 'File' }), h('th', { text: 'Type' }), h('th', { text: 'Size' }))), tbody)));
        return r.card;
    }

    function drawExport(d) {
        return h('div', { class: 'cai-result' }, h('div', { class: 'cai-download' },
            h('span', { class: 'cai-download__icon' }, icon(d.format === 'pdf' ? 'file-text' : 'file-spreadsheet')),
            h('div', { class: 'cai-grow' }, h('div', { text: d.title || d.filename }), h('div', { class: 'cai-muted cai-small', text: num(d.rows) + ' rows · ' + String(d.format || '').toUpperCase() + ' · link works for 24 hours' })),
            h('a', { class: 'cai-btn cai-btn--primary', href: cfg.api + '/export/' + encodeURIComponent(d.token), download: d.filename || '' }, icon('download'), 'Download')));
    }

    function drawDeleted(d) {
        var rows = d.rows || [];
        var r = resultCard('trash-2', 'Moved to the recycle bin', h('span', { class: 'cai-badge', text: rows.length + ' objects' }));
        var ul = h('ul', { class: 'cai-allow' });
        rows.forEach(function (o) { ul.appendChild(h('li', null, icon('check'), o.path || o.key || '', ' ', h('span', { class: 'cai-muted', text: '#' + o.id }))); });
        r.card.appendChild(h('div', { class: 'cai-result__body' }, ul));
        if (d.failed && d.failed.length) r.card.appendChild(failedList(d.failed));
        return r.card;
    }

    function drawWorkflow(d) {
        var r = resultCard('workflow', d.title || 'Workflow');
        r.card.appendChild(h('div', { class: 'cai-result__body' }, h('pre', { class: 'cai-pre', text: JSON.stringify(d.rows || d, null, 2) })));
        return r.card;
    }

    function failedList(failed) {
        var box = h('div', { class: 'cai-callout cai-callout--error cai-pending__warn' }, icon('triangle-alert'));
        var ul = h('ul');
        failed.forEach(function (f) { ul.appendChild(h('li', { text: (f.id ? '#' + f.id + ': ' : '') + (f.message || f.error || fmtValue(f)) })); });
        box.appendChild(h('div', null, 'Some could not be changed:', ul));
        return box;
    }

    function drawPending(d, msg) {
        var a = d.action || {};
        var p = a.preview || {};
        var danger = !!p.destructive;
        var badge = { pending: ['cai-badge--amber', 'Waiting for you'], done: ['cai-badge--green', 'Saved'], cancelled: ['', 'Cancelled'], failed: ['cai-badge--red', 'Failed'], expired: ['', 'Expired'], running: ['cai-badge--blue', 'Saving…'] }[a.status] || ['', a.status];
        var card = h('div', { class: 'cai-result cai-pending' + (danger ? ' cai-pending--danger' : '') },
            h('div', { class: 'cai-result__head' }, icon(danger ? 'trash-2' : 'pencil'), h('span', { class: 'cai-grow', text: p.title || 'Change to confirm' }), h('span', { class: 'cai-badge ' + badge[0], text: badge[1] })));
        if (p.summary) card.appendChild(h('div', { class: 'cai-result__body', text: p.summary }));

        var changes = p.changes || [];
        if (changes.length) {
            var tbody = h('tbody');
            var withObject = changes.some(function (c) { return !!c.object; });
            var withBefore = changes.some(function (c) { return c.before !== undefined && c.before !== null && c.before !== ''; });
            changes.forEach(function (c) {
                tbody.appendChild(h('tr', null,
                    withObject ? h('td', { class: 'cai-table__path', text: c.object || '' }) : null,
                    h('td', { text: c.label || '' }),
                    withBefore ? h('td', null, c.before === undefined || c.before === null || c.before === '' ? h('span', { class: 'cai-muted', text: '—' }) : h('span', { class: 'cai-diff__before', text: fmtValue(c.before) })) : null,
                    h('td', null, h('span', { class: 'cai-diff__after', text: fmtValue(c.after) }))));
            });
            card.appendChild(h('div', { class: 'cai-table-wrap' }, h('table', { class: 'cai-table' },
                h('thead', null, h('tr', null, withObject ? h('th', { text: 'Object' }) : null, h('th', { text: 'Field' }), withBefore ? h('th', { text: 'Now' }) : null, h('th', { text: withBefore ? 'After' : 'Value' }))), tbody)));
        }
        (p.warnings || []).forEach(function (w) {
            card.appendChild(h('div', { class: 'cai-callout cai-callout--warn cai-pending__warn' }, icon('triangle-alert'), h('div', { text: w })));
        });

        if (a.result) {
            card.appendChild(h('div', { class: 'cai-pending__actions' }, h('span', { class: a.result.status === 'done' ? '' : 'cai-muted', text: a.result.summary || '' })));
            if (a.result.display) card.appendChild(h('div', { class: 'cai-result__body' }, drawDisplay(a.result.display, msg)));
            if (a.result.failed && a.result.failed.length) card.appendChild(failedList(a.result.failed));
        }

        if (a.status === 'pending') {
            var confirmBtn = h('button', { type: 'button', class: 'cai-btn ' + (danger ? 'cai-btn--danger' : 'cai-btn--primary') }, icon(danger ? 'trash-2' : 'check'), danger ? 'Delete' : 'Confirm and save');
            var cancelBtn = h('button', { type: 'button', class: 'cai-btn' }, 'Cancel');
            var note = h('span', { class: 'cai-muted cai-small', text: a.expiresAt ? 'Open until ' + new Date(a.expiresAt).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' }) : '' });
            var settle = function (path, onDone) {
                confirmBtn.disabled = true; cancelBtn.disabled = true;
                api('POST', '/actions/' + encodeURIComponent(a.id) + '/' + path, {}).then(onDone).catch(function (err) {
                    if (err.status === 409) { a.status = 'expired'; a.result = { summary: err.message }; }
                    else { toast(err.message, true); confirmBtn.disabled = false; cancelBtn.disabled = false; return; }
                    finish();
                });
            };
            var finish = function () {
                saveChat();
                var parent = card.parentNode;
                if (parent) parent.replaceChild(drawPending(d, msg), card);
            };
            confirmBtn.addEventListener('click', function () {
                settle('confirm', function (res) {
                    a.status = res.status === 'done' ? 'done' : 'failed';
                    a.result = res;
                    toast(res.summary || (res.status === 'done' ? 'Saved.' : 'Not saved.'), res.status !== 'done');
                    finish();
                });
            });
            cancelBtn.addEventListener('click', function () {
                settle('cancel', function () { a.status = 'cancelled'; a.result = { summary: 'Nothing was changed.' }; finish(); });
            });
            card.appendChild(h('div', { class: 'cai-pending__actions' }, confirmBtn, cancelBtn, note));
        }
        return card;
    }

    function renderSide() {
        var m = state.meta || {};
        var p = m.policy || {};
        var mods = p.modules || {};
        var ops = p.operations || {};
        var side = h('aside', { class: 'cai-side', 'aria-label': 'What the assistant may do' });
        var rows = [
            ['Read data', ops.read && mods.objects],
            ['Create objects', ops.create && mods.objects],
            ['Update objects', ops.update && mods.objects],
            ['Delete objects', ops['delete'] && mods.objects],
            ['Assets', mods.assets && ops.read],
            ['Reports' + ((p.reportFormats || []).length ? ' (' + p.reportFormats.join(', ').toUpperCase() + ')' : ''), mods.reports && (p.reportFormats || []).length],
            ['Workflow steps', mods.workflow]
        ];
        var ul = h('ul', { class: 'cai-allow' });
        rows.forEach(function (r) {
            ul.appendChild(h('li', { class: r[1] ? '' : 'is-off' }, icon(r[1] ? 'check' : 'ban'), r[0]));
        });
        var classesText = p.classMode === 'only' ? (p.classes || []).join(', ') : 'All classes';
        side.appendChild(h('section', { class: 'cai-card cai-card__body' },
            h('h2', { text: 'What it may do for you' }), ul,
            h('p', { class: 'cai-muted cai-small', text: 'Classes: ' + classesText + '. Up to ' + (p.maxBulk || 0) + ' objects per change. Your own Catlyn rights still apply.' })));

        var usage = h('section', { class: 'cai-card cai-card__body', id: 'cai-usage' });
        side.appendChild(usage);
        fillUsage(usage);
        if (cfg.canConfigure) {
            side.appendChild(h('button', { type: 'button', class: 'cai-btn', onclick: function () { show('permissions'); } }, icon('sliders-horizontal'), 'Change permissions'));
        }
        return side;
    }

    function fillUsage(box) {
        var m = state.meta || {};
        clear(box);
        box.appendChild(h('h2', { text: 'Your questions today' }));
        var limit = m.dailyLimit || 0;
        box.appendChild(h('div', null, h('strong', { text: num(m.usedToday) }), limit ? h('span', { class: 'cai-muted', text: ' of ' + num(limit) }) : h('span', { class: 'cai-muted', text: ' (no daily limit)' })));
        if (limit) {
            var pct = Math.min(100, Math.round((m.usedToday || 0) * 100 / limit));
            var bar = h('span');
            bar.style.width = pct + '%';
            box.appendChild(h('div', { class: 'cai-meter', role: 'progressbar', 'aria-valuenow': String(pct), 'aria-valuemin': '0', 'aria-valuemax': '100' }, bar));
        }
    }

    function refreshUsage() {
        var box = document.getElementById('cai-usage');
        if (box) fillUsage(box);
    }

    // ---- admin: shared -----------------------------------------------------

    var admin = { data: null };

    function loadSettings() {
        return api('GET', '/settings').then(function (data) { admin.data = data; return data; });
    }

    function adminView(build) {
        main.appendChild(loading());
        loadSettings().then(function (data) {
            clear(main);
            build(data);
        }).catch(function (err) { clear(main); main.appendChild(errorBox(err)); });
    }

    function saveSettings(settings, extra, button) {
        button.disabled = true;
        var body = Object.assign({ settings: settings, version: admin.data.version }, extra || {});
        return api('POST', '/settings', body).then(function (data) {
            admin.data = data;
            toast('Saved.');
            return refreshMeta().then(function () { return data; });
        }).catch(function (err) {
            if (err.status === 409) toast('Someone else changed these settings. Reload the page to see their version.', true);
            else toast(err.message, true);
            throw err;
        }).finally(function () { button.disabled = false; });
    }

    function checkbox(name, checked, label, hint, onchange, disabled) {
        var input = h('input', { type: 'checkbox', name: name, checked: !!checked, disabled: !!disabled });
        var box = h('label', { class: 'cai-option' + (checked ? ' is-on' : '') + (disabled ? ' is-disabled' : '') }, input,
            h('span', null, h('span', { class: 'cai-option__title', text: label }), hint ? h('span', { class: 'cai-option__hint', text: hint }) : null));
        input.addEventListener('change', function () { box.classList.toggle('is-on', input.checked); if (onchange) onchange(input.checked); });
        return box;
    }

    // ---- admin: permissions -----------------------------------------------

    var MODULE_INFO = {
        objects: ['Data objects', 'Products, categories and every other class.'],
        assets: ['Assets', 'Find images and files. It never changes them.'],
        reports: ['Reports and exports', 'Lists as CSV, Excel or PDF downloads.'],
        workflow: ['Workflow', 'See and move objects through workflow steps.']
    };
    var OP_INFO = {
        read: ['Read', 'Search, look up and count.'],
        create: ['Create', 'Make new objects from what the user gives.'],
        update: ['Update', 'Change values, publish or unpublish.'],
        'delete': ['Delete', 'Moves objects to the recycle bin.']
    };

    function renderPermissions() {
        adminView(function (data) {
            var s = JSON.parse(JSON.stringify(data.settings));
            var p = s.policy;
            if (!p.roleRules || Array.isArray(p.roleRules)) p.roleRules = {};
            var formats = data.formatsAvailable || [];
            var card = h('div', { class: 'cai-card' });

            card.appendChild(h('div', { class: 'cai-section' },
                h('label', { class: 'cai-switch' }, h('input', { type: 'checkbox', checked: s.enabled, onchange: function (e) { s.enabled = e.target.checked; } }), 'Assistant is on for this project'),
                h('p', { class: 'cai-muted cai-small', text: 'Only users with the "AI Assistant" permission see it. When it is off, nobody can use it.' })));

            var modGrid = h('div', { class: 'cai-grid' });
            Object.keys(MODULE_INFO).forEach(function (k) {
                modGrid.appendChild(checkbox('mod-' + k, p.modules[k], MODULE_INFO[k][0], MODULE_INFO[k][1], function (v) { p.modules[k] = v; }));
            });
            card.appendChild(h('div', { class: 'cai-section' }, h('h2', { text: 'Which parts of Catlyn' }), h('p', { text: 'The assistant answers and acts only inside the parts you tick.' }), modGrid));

            var opGrid = h('div', { class: 'cai-grid' });
            Object.keys(OP_INFO).forEach(function (k) {
                opGrid.appendChild(checkbox('op-' + k, p.operations[k], OP_INFO[k][0], OP_INFO[k][1], function (v) { p.operations[k] = v; }));
            });
            card.appendChild(h('div', { class: 'cai-section' }, h('h2', { text: 'What it may do' }), h('p', { text: 'Untick Create, Update and Delete for a read-only assistant. Every change still waits for the user to confirm it.' }), opGrid));

            // Classes
            var classList = h('div', { class: 'cai-fieldlist' });
            (data.classes || []).forEach(function (c) {
                var cb = h('input', { type: 'checkbox', checked: p.classes.indexOf(c.name) !== -1, onchange: function (e) {
                    if (e.target.checked) { if (p.classes.indexOf(c.name) === -1) p.classes.push(c.name); }
                    else p.classes = p.classes.filter(function (x) { return x !== c.name; });
                } });
                classList.appendChild(h('label', null, cb, c.title || c.name));
            });
            var modeSel = h('select', { class: 'cai-select', id: 'cai-class-mode', onchange: function (e) { p.classMode = e.target.value; classList.hidden = p.classMode !== 'only'; } },
                h('option', { value: 'all', selected: p.classMode === 'all' }, 'All classes'),
                h('option', { value: 'only', selected: p.classMode === 'only' }, 'Only the classes I pick'));
            classList.hidden = p.classMode !== 'only';
            card.appendChild(h('div', { class: 'cai-section' }, h('h2', { text: 'Classes' }), h('p', { text: 'Limit the assistant to some classes, for example only Product.' }),
                h('div', { class: 'cai-field' }, h('label', { for: 'cai-class-mode', text: 'The assistant works with' }), modeSel), classList));

            // Hidden fields
            var hiddenWrap = h('div');
            (data.classes || []).forEach(function (c) {
                if (!c.fields || !c.fields.length) return;
                var list = h('div', { class: 'cai-fieldlist' });
                c.fields.forEach(function (f) {
                    list.appendChild(h('label', null, h('input', { type: 'checkbox', 'data-field': f.name, checked: p.hiddenFields.indexOf(f.name) !== -1, onchange: function (e) {
                        if (e.target.checked) { if (p.hiddenFields.indexOf(f.name) === -1) p.hiddenFields.push(f.name); }
                        else p.hiddenFields = p.hiddenFields.filter(function (x) { return x !== f.name; });
                        Array.prototype.forEach.call(card.querySelectorAll('input[data-field="' + CSS.escape(f.name) + '"]'), function (other) { other.checked = e.target.checked; });
                    } }), f.title || f.name));
                });
                hiddenWrap.appendChild(h('details', { class: 'cai-details' }, h('summary', { text: (c.title || c.name) + ' (' + c.fields.length + (c.fields.length === 1 ? ' field)' : ' fields)') }), list));
            });
            card.appendChild(h('div', { class: 'cai-section' }, h('h2', { text: 'Hidden fields' }), h('p', { text: 'Ticked fields are never read, shown, exported or changed by the assistant, for example cost prices. A field name is hidden in every class that has it.' }), hiddenWrap));

            // Reports and limits
            var fmtGrid = h('div', { class: 'cai-grid' });
            ['csv', 'xlsx', 'pdf'].forEach(function (f) {
                var available = formats.indexOf(f) !== -1;
                fmtGrid.appendChild(checkbox('fmt-' + f, p.reportFormats.indexOf(f) !== -1 && available, f === 'xlsx' ? 'Excel (XLSX)' : f.toUpperCase(),
                    available ? null : (f === 'xlsx' ? 'Needs phpoffice/phpspreadsheet installed' : 'Needs dompdf/dompdf installed'),
                    function (v) {
                        p.reportFormats = p.reportFormats.filter(function (x) { return x !== f; });
                        if (v) p.reportFormats.push(f);
                    }, !available));
            });
            var bulk = h('input', { type: 'number', class: 'cai-input cai-input--short', id: 'cai-maxbulk', min: '1', max: '200', value: String(p.maxBulk), onchange: function (e) { p.maxBulk = parseInt(e.target.value, 10) || 1; } });
            var daily = h('input', { type: 'number', class: 'cai-input cai-input--short', id: 'cai-daily', min: '0', max: '100000', value: String(s.dailyLimit), onchange: function (e) { s.dailyLimit = parseInt(e.target.value, 10) || 0; } });
            card.appendChild(h('div', { class: 'cai-section' }, h('h2', { text: 'Reports and limits' }), h('p', { text: 'Report formats users may download, and how much one person can do.' }), fmtGrid,
                h('div', { class: 'cai-row cai-row--fields' },
                    h('div', { class: 'cai-field' }, h('label', { for: 'cai-maxbulk', text: 'Most objects in one change' }), bulk),
                    h('div', { class: 'cai-field' }, h('label', { for: 'cai-daily', text: 'Questions per user per day' }), daily, h('span', { class: 'cai-field__hint', text: '0 means no limit.' })))));

            // Role rules
            var roles = data.roles || [];
            var roleBody = h('tbody');
            var cols = Object.keys(OP_INFO).concat(Object.keys(MODULE_INFO));
            roles.forEach(function (role) {
                var rule = p.roleRules[String(role.id)] || { modules: {}, operations: {} };
                var tr = h('tr', null, h('td', { text: role.name }));
                cols.forEach(function (k) {
                    var isOp = !!OP_INFO[k];
                    var group = isOp ? 'operations' : 'modules';
                    var on = rule[group] && rule[group][k] === false ? false : true;
                    var offAbove = p[group] && p[group][k] === false;
                    tr.appendChild(h('td', null, h('input', { type: 'checkbox', checked: on && !offAbove, disabled: offAbove, title: offAbove ? 'Turned off for everyone above' : null, 'aria-label': role.name + ': ' + (isOp ? OP_INFO[k][0] : MODULE_INFO[k][0]), onchange: function (e) {
                        var r = p.roleRules[String(role.id)] || { modules: {}, operations: {} };
                        r[group] = r[group] || {};
                        r[group][k] = e.target.checked;
                        p.roleRules[String(role.id)] = r;
                    } })));
                });
                roleBody.appendChild(tr);
            });
            var roleSection = h('div', { class: 'cai-section' }, h('h2', { text: 'Rules per role' }),
                h('p', { text: 'Untick to take something away from users with that role. A role can only narrow what is allowed above, never add to it.' }));
            if (roles.length) {
                roleSection.appendChild(h('div', { class: 'cai-table-wrap' }, h('table', { class: 'cai-table cai-roles' },
                    h('thead', null, h('tr', null, h('th', { text: 'Role' }), cols.map(function (k) { return h('th', { text: (OP_INFO[k] || MODULE_INFO[k])[0] }); }))), roleBody)));
            } else {
                roleSection.appendChild(h('p', { class: 'cai-muted', text: 'This project has no roles yet.' }));
            }
            card.appendChild(roleSection);

            var saveBtn = h('button', { type: 'button', class: 'cai-btn cai-btn--primary' }, icon('check'), 'Save permissions');
            saveBtn.addEventListener('click', function () {
                saveSettings(s, null, saveBtn).then(function () { show('permissions'); }).catch(function () {});
            });
            main.appendChild(h('div', { class: 'cai-stack' }, card, h('div', { class: 'cai-actionbar' }, h('span', { class: 'cai-muted cai-small', text: 'Applies to new questions straight away.' }), saveBtn)));
        });
    }

    // ---- admin: activity ---------------------------------------------------

    var KIND_LABEL = { chat: 'Question', read: 'Read', prepare: 'Prepared change', confirm: 'Confirmed change', cancel: 'Cancelled', blocked: 'Blocked', settings: 'Settings' };
    var activity = { page: 1, kind: '', status: '', q: '' };

    function renderActivity() {
        var wrap = h('div');
        main.appendChild(wrap);
        loadActivity(wrap);
    }

    function loadActivity(wrap) {
        clear(wrap);
        wrap.appendChild(loading());
        var qs = '?page=' + activity.page + '&kind=' + encodeURIComponent(activity.kind) + '&status=' + encodeURIComponent(activity.status) + '&q=' + encodeURIComponent(activity.q);
        api('GET', '/audit' + qs).then(function (data) {
            clear(wrap);
            var t = data.today || {};
            var w = data.week || {};
            wrap.appendChild(h('div', { class: 'cai-stats' },
                stat(t.questions, 'Questions today'), stat(t.changes, 'Changes saved today'), stat(t.blocked, 'Blocked today'), stat(w.tokens, 'Tokens in the last 7 days')));

            var kindSel = h('select', { class: 'cai-select', 'aria-label': 'Kind' }, h('option', { value: '' }, 'Everything'));
            Object.keys(KIND_LABEL).forEach(function (k) { kindSel.appendChild(h('option', { value: k, selected: activity.kind === k }, KIND_LABEL[k])); });
            var statusSel = h('select', { class: 'cai-select', 'aria-label': 'Result' }, h('option', { value: '' }, 'Any result'),
                h('option', { value: 'ok', selected: activity.status === 'ok' }, 'OK'), h('option', { value: 'error', selected: activity.status === 'error' }, 'Error'),
                h('option', { value: 'blocked', selected: activity.status === 'blocked' }, 'Blocked'));
            var search = h('input', { type: 'search', class: 'cai-input', placeholder: 'Search text or user', value: activity.q, 'aria-label': 'Search' });
            var form = h('form', { class: 'cai-filters' }, kindSel, statusSel, search, h('button', { type: 'submit', class: 'cai-btn' }, icon('search'), 'Filter'));
            form.addEventListener('submit', function (e) {
                e.preventDefault();
                activity = { page: 1, kind: kindSel.value, status: statusSel.value, q: search.value.trim() };
                loadActivity(wrap);
            });

            var tbody = h('tbody');
            (data.items || []).forEach(function (row) {
                var detail = h('tr', { class: 'cai-log-detail', hidden: true }, h('td', { colspan: '6' },
                    row.prompt ? h('p', null, h('strong', { text: 'Asked: ' }), row.prompt) : null,
                    h('pre', { class: 'cai-pre', text: JSON.stringify(row.details || {}, null, 2) })));
                var tr = h('tr', { class: 'cai-log-row', tabindex: '0', 'aria-expanded': 'false' },
                    h('td', { class: 'cai-table__num', text: fmtDate(row.created_at) }),
                    h('td', { text: row.user_name || ('#' + row.user_id) }),
                    h('td', null, h('span', { class: 'cai-badge', text: KIND_LABEL[row.kind] || row.kind })),
                    h('td', { text: row.tool || '' }),
                    h('td', null, h('span', { class: 'cai-badge ' + (row.status === 'ok' ? 'cai-badge--green' : row.status === 'error' ? 'cai-badge--red' : 'cai-badge--amber'), text: row.status })),
                    h('td', { text: row.summary || '' }));
                var toggle = function () { detail.hidden = !detail.hidden; tr.setAttribute('aria-expanded', detail.hidden ? 'false' : 'true'); };
                tr.addEventListener('click', toggle);
                tr.addEventListener('keydown', function (e) { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); toggle(); } });
                tbody.appendChild(tr);
                tbody.appendChild(detail);
            });

            var card = h('div', { class: 'cai-card' }, form);
            if (!(data.items || []).length) card.appendChild(h('div', { class: 'cai-card__body cai-muted', text: 'Nothing logged yet.' }));
            else card.appendChild(h('div', { class: 'cai-table-wrap' }, h('table', { class: 'cai-table' },
                h('thead', null, h('tr', null, ['When', 'User', 'Kind', 'Tool', 'Result', 'Summary'].map(function (x) { return h('th', { text: x }); }))), tbody)));

            var pages = Math.max(1, Math.ceil((data.total || 0) / 50));
            var prev = h('button', { type: 'button', class: 'cai-btn cai-btn--sm', disabled: activity.page <= 1, onclick: function () { activity.page--; loadActivity(wrap); } }, 'Newer');
            var next = h('button', { type: 'button', class: 'cai-btn cai-btn--sm', disabled: activity.page >= pages, onclick: function () { activity.page++; loadActivity(wrap); } }, 'Older');
            card.appendChild(h('div', { class: 'cai-pager' }, h('span', { class: 'cai-muted cai-small', text: num(data.total) + ' entries · page ' + activity.page + ' of ' + pages }), h('div', { class: 'cai-row' }, prev, next)));
            wrap.appendChild(card);
        }).catch(function (err) { clear(wrap); wrap.appendChild(errorBox(err)); });
    }

    function stat(value, label) {
        return h('div', { class: 'cai-card cai-stat' }, h('div', { class: 'cai-stat__value', text: num(value) }), h('div', { class: 'cai-stat__label', text: label }));
    }

    // ---- admin: setup ------------------------------------------------------

    function renderSetup() {
        adminView(function (data) {
            var s = JSON.parse(JSON.stringify(data.settings));
            var key = data.key || {};
            var keyInput = h('input', { type: 'password', class: 'cai-input', id: 'cai-key', autocomplete: 'off', placeholder: key.set ? 'Leave empty to keep the saved key' : 'Paste the API key, or env:VARIABLE_NAME' });
            var clearKey = false;

            var field = function (id, label, control, hint) {
                return h('div', { class: 'cai-field' }, h('label', { for: id, text: label }), control, hint ? h('span', { class: 'cai-field__hint', text: hint }) : null);
            };
            var text = function (id, prop, placeholder) {
                return h('input', { type: 'text', class: 'cai-input', id: id, value: s[prop] || '', placeholder: placeholder || '', onchange: function (e) { s[prop] = e.target.value.trim(); } });
            };

            var providerSel = h('select', { class: 'cai-select', id: 'cai-provider', onchange: function (e) {
                s.provider = e.target.value;
                baseField.hidden = s.provider !== 'openai';
                fbField.hidden = s.provider !== 'anthropic';
                if (s.provider === 'anthropic' && !s.model) { s.model = 'claude-opus-5-5'; modelInput.value = s.model; }
            } }, h('option', { value: 'anthropic', selected: s.provider === 'anthropic' }, 'Anthropic Claude'),
                h('option', { value: 'openai', selected: s.provider === 'openai' }, 'OpenAI-compatible API'));
            var modelInput = text('cai-model', 'model', 'claude-opus-5-5');
            var baseField = field('cai-base', 'Base URL', text('cai-base', 'baseUrl', 'https://api.example.com/v1'), 'For a self-hosted or other OpenAI-compatible model.');
            baseField.hidden = s.provider !== 'openai';
            var effortSel = h('select', { class: 'cai-select', id: 'cai-effort', onchange: function (e) { s.effort = e.target.value; } },
                ['low', 'medium', 'high'].map(function (v) { return h('option', { value: v, selected: s.effort === v }, v.charAt(0).toUpperCase() + v.slice(1)); }));
            var fbField = h('div', { class: 'cai-field' }, h('label', { class: 'cai-switch' }, h('input', { type: 'checkbox', checked: s.fallbacks, onchange: function (e) { s.fallbacks = e.target.checked; } }), 'Retry on a backup model if Claude declines'),
                h('span', { class: 'cai-field__hint', text: 'Only for current Claude models on the Anthropic API.' }));
            fbField.hidden = s.provider !== 'anthropic';
            var steps = h('input', { type: 'number', class: 'cai-input cai-input--short', id: 'cai-steps', min: '1', max: '20', value: String(s.maxSteps), onchange: function (e) { s.maxSteps = parseInt(e.target.value, 10) || 1; } });

            var keyState = key.set
                ? h('div', { class: 'cai-row' }, h('span', { class: 'cai-badge ' + (key.broken ? 'cai-badge--red' : 'cai-badge--green') }, icon('key-round'), key.source === 'env' ? 'From ' + key.hint : 'Saved ' + (key.hint || '')),
                    h('button', { type: 'button', class: 'cai-btn cai-btn--ghost cai-btn--sm', onclick: function (e) { clearKey = true; e.currentTarget.parentNode.replaceChild(h('span', { class: 'cai-muted cai-small', text: 'The key will be removed when you save.' }), e.currentTarget); } }, 'Remove'))
                : h('span', { class: 'cai-badge cai-badge--amber' }, 'No key saved');

            var result = h('div', { 'aria-live': 'polite' });
            var card = h('div', { class: 'cai-card' },
                h('div', { class: 'cai-section' }, h('h2', { text: 'Model' }), h('p', { text: 'The assistant sends questions, tool results and the project\'s field names to this model. Data stays in Catlyn otherwise.' }),
                    field('cai-name', 'Assistant name', text('cai-name', 'assistantName', 'Catlyn Assistant')),
                    field('cai-provider', 'Provider', providerSel),
                    field('cai-model', 'Model', modelInput, 'claude-opus-5-5 is a good default.'),
                    baseField,
                    field('cai-effort', 'Effort', effortSel, 'Higher thinks longer and costs more. Medium suits most catalog work.'),
                    fbField),
                h('div', { class: 'cai-section' }, h('h2', { text: 'API key' }),
                    h('p', { text: 'Stored encrypted in the database. You can also write env:ANTHROPIC_API_KEY to read it from the server environment.' }),
                    data.dedicatedEncryptionKey ? null : h('div', { class: 'cai-callout cai-callout--warn' }, icon('triangle-alert'),
                        h('div', { text: 'No CATLYN_AI_ASSISTANT_KEY is set, so keys are encrypted with the app secret. Set a dedicated key in .env for production.' })),
                    keyState, h('div', { class: 'cai-field' }, h('label', { for: 'cai-key', text: key.set ? 'Replace key' : 'Key' }), keyInput)),
                h('div', { class: 'cai-section' }, h('h2', { text: 'Limits' }),
                    field('cai-steps', 'Most tool steps per question', steps, 'Stops runaway loops. 8 is plenty for search, create and export.')),
                h('div', { class: 'cai-section cai-section--result' }, result));

            var testBtn = h('button', { type: 'button', class: 'cai-btn' }, icon('refresh-cw'), 'Test connection');
            var saveBtn = h('button', { type: 'button', class: 'cai-btn cai-btn--primary' }, icon('check'), 'Save');
            testBtn.addEventListener('click', function () {
                testBtn.disabled = true;
                clear(result);
                result.appendChild(loading('Asking the model…'));
                api('POST', '/settings/test', { settings: s, apiKey: keyInput.value.trim(), clearKey: clearKey }).then(function (res) {
                    clear(result);
                    result.appendChild(h('div', { class: 'cai-callout cai-callout--ok' }, icon('circle-check'), h('div', { text: res.model + ' answered in ' + res.ms + ' ms.' })));
                }).catch(function (err) { clear(result); result.appendChild(errorBox(err)); }).finally(function () { testBtn.disabled = false; });
            });
            saveBtn.addEventListener('click', function () {
                saveSettings(s, { apiKey: keyInput.value.trim(), clearKey: clearKey }, saveBtn).then(function () { show('setup'); }).catch(function (err) {
                    if (err.errors && Object.keys(err.errors).length) {
                        clear(result);
                        result.appendChild(errorBox({ message: Object.keys(err.errors).map(function (k) { return err.errors[k]; }).join(' ') }));
                    }
                });
            });
            main.appendChild(h('div', { class: 'cai-stack' }, card, h('div', { class: 'cai-actionbar' }, testBtn, saveBtn)));
        });
    }

    // ---- start -------------------------------------------------------------

    function refreshMeta() {
        return api('GET', '/meta').then(function (meta) {
            state.meta = meta;
            document.getElementById('cai-title').textContent = meta.assistantName || 'AI Assistant';
            renderStatus();
            return meta;
        });
    }

    refreshMeta().then(function (meta) {
        if (cfg.canConfigure && !meta.configured) show('setup');
        else show('chat');
    }).catch(function (err) {
        clear(main);
        main.setAttribute('aria-busy', 'false');
        main.appendChild(errorBox(err));
    });
})();
