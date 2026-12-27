/* Template editor: drag the elements on the page and edit their properties. */
(function() {
    var root = document.getElementById('nvc-editor');
    if (!root) { return; }
    var S = JSON.parse(root.getAttribute('data-editor'));
    var page = root.querySelector('.nvc__page'), form = document.getElementById('nvc-form');
    var list = document.getElementById('nvc-list'), props = document.getElementById('nvc-props');
    var sel = 'name', dirty = false, past = [], guides = [], SLOTS = ['extra', 'extra2', 'extra3', 'extra4'];
    var $ = function(id) { return document.getElementById(id); };
    var scale = function() { return page.clientWidth / S.pw; };
    var isImg = function(k) { return k === 'logo' || k === 'qr'; };
    var sample = JSON.parse(root.getAttribute('data-sample'));
    function fill(t) {
        return t.replace(/\{(\w+)\}/g, function(m, k) { return sample[k] === undefined ? m : sample[k]; });
    }
    function rich(node, t) {
        node.textContent = '';
        fill(t).split('**').forEach(function(p, i) {
            var e = document.createElement(i % 2 ? 'b' : 'span');
            e.textContent = p;
            node.appendChild(e);
        });
    }
    function remember() {
        past.push(JSON.stringify(S.elements));
        if (past.length > 60) { past.shift(); }
        $('nvc-undo').disabled = false;
    }
    function undo() {
        if (!past.length) { return; }
        S.elements = JSON.parse(past.pop());
        $('nvc-undo').disabled = !past.length;
        dirty = true;
        panel(); draw();
    }
    function say(t) { $('nvc-status').textContent = t; }
    function draw() {
        var k = scale();
        page.querySelectorAll('.nvc__el, .nvc__guide').forEach(function(n) { n.remove(); });
        page.style.backgroundImage = S.images.background ? 'url("' + S.images.background + '")' : '';
        page.classList.toggle('has-bg', !!S.images.background);
        Object.keys(S.elements).forEach(function(key) {
            var e = S.elements[key];
            if (!e.on) { return; }
            var n = document.createElement('div');
            n.className = 'nvc__el' + (key === sel ? ' is-selected' : '');
            n.dataset.key = key;
            n.tabIndex = 0;
            n.setAttribute('aria-label', S.labels[key]);
            n.style.left = e.x * k + 'px';
            n.style.top = e.y * k + 'px';
            n.style.width = e.w * k + 'px';
            n.style.textAlign = {L: 'left', C: 'center', R: 'right', J: 'justify'}[e.align];
            if (key === 'qr') {
                n.style.height = e.w * k + 'px';
                n.classList.add('nvc__qr');
                n.textContent = 'QR';
            } else if (key === 'logo') {
                n.style.height = 24 * k + 'px';
                img(n, S.images.logo, e.align) || (n.classList.add('nvc__ph'), n.textContent = S.labels.logo);
            } else {
                var t = n;
                if (key === 'sign1' || key === 'sign2') {
                    var box = document.createElement('div');
                    box.style.height = 19 * k + 'px';
                    box.className = 'nvc__sign';
                    img(box, S.images[key], 'C');
                    n.appendChild(box);
                    t = document.createElement('div');
                    n.appendChild(t);
                }
                t.style.fontSize = e.size * 0.3528 * k + 'px';
                t.style.fontWeight = e.bold ? 700 : 400;
                if (key === 'title' || key === 'name') { t.style.color = S.dark; t.style.whiteSpace = 'nowrap'; }
                rich(t, e.text);
            }
            if (key === sel) {
                var h = document.createElement('span');
                h.className = 'nvc__handle';
                n.appendChild(h);
            }
            page.appendChild(n);
        });
        guides.forEach(function(g) {
            var l = document.createElement('div');
            l.className = 'nvc__guide nvc__guide--' + g[0];
            l.style[g[0] === 'v' ? 'left' : 'top'] = g[1] * k + 'px';
            page.appendChild(l);
        });
        list.querySelectorAll('button').forEach(function(b) {
            b.setAttribute('aria-pressed', b.dataset.key === sel);
            b.classList.toggle('is-off', !S.elements[b.dataset.key].on);
        });
    }
    function img(n, src, align) {
        if (!src) { return false; }
        var i = document.createElement('img');
        i.src = src; i.alt = ''; i.draggable = false;
        i.style.objectPosition = align === 'R' ? 'right' : (align === 'C' ? 'center' : 'left');
        n.appendChild(i);
        return true;
    }
    function panel() {
        var e = S.elements[sel];
        $('nvc-label').textContent = S.labels[sel];
        $('p-on').checked = !!e.on;
        ['x', 'y', 'w', 'size'].forEach(function(p) { $('p-' + p).value = e[p]; });
        $('p-align').value = e.align;
        $('p-bold').checked = !!e.bold;
        $('p-text').value = e.text;
        props.classList.toggle('is-img', isImg(sel));
    }
    function pick(k) { sel = k; panel(); draw(); }
    Object.keys(S.labels).forEach(function(k) {
        var b = document.createElement('button');
        b.type = 'button';
        b.dataset.key = k;
        b.textContent = S.labels[k];
        b.addEventListener('click', function() { pick(k); });
        dragFrom(b, function(x, y) { place(k, x, y); });
        list.appendChild(b);
    });
    props.addEventListener('focusin', function(ev) { if (ev.target.id) { ev.target.dataset.fresh = 1; } });
    props.addEventListener('input', function(ev) {
        if (ev.target.dataset.fresh) { remember(); delete ev.target.dataset.fresh; }
        var p = ev.target.id.slice(2), e = S.elements[sel];
        if (p === 'on' || p === 'bold') { e[p] = ev.target.checked ? 1 : 0; }
        else if (p === 'align' || p === 'text') { e[p] = ev.target.value; }
        else if (['x', 'y', 'w', 'size'].indexOf(p) >= 0) { var v = parseFloat(ev.target.value); if (!isNaN(v)) { e[p] = v; } }
        dirty = true;
        draw();
    });
    root.querySelectorAll('[data-var]').forEach(function(b) {
        b.addEventListener('click', function() {
            var t = $('p-text');
            if (isImg(sel)) { return; }
            remember();
            t.setRangeText(b.dataset.var, t.selectionStart, t.selectionEnd, 'end');
            t.dispatchEvent(new Event('input', {bubbles: true}));
            t.focus();
        });
        dragFrom(b, function(x, y) { placeVar(b.dataset.var, x, y); });
    });
    /* Lets a button of the side list be dragged onto the page. A plain click keeps working. */
    function dragFrom(btn, drop) {
        btn.classList.add('nvc__drag');
        btn.addEventListener('pointerdown', function(ev) {
            if (ev.button) { return; }
            var sx = ev.clientX, sy = ev.clientY, ghost = null;
            btn.setPointerCapture(ev.pointerId);
            function over(m) {
                var r = page.getBoundingClientRect();
                return m.clientX >= r.left && m.clientX <= r.right && m.clientY >= r.top && m.clientY <= r.bottom ? r : null;
            }
            function mv(m) {
                if (!ghost) {
                    if (Math.abs(m.clientX - sx) + Math.abs(m.clientY - sy) < 6) { return; }
                    ghost = document.createElement('div');
                    ghost.className = 'nvc__ghost';
                    ghost.textContent = btn.textContent;
                    root.appendChild(ghost);
                }
                ghost.style.left = m.clientX + 'px';
                ghost.style.top = m.clientY + 'px';
                page.classList.toggle('is-target', !!over(m));
            }
            function end(m) {
                btn.removeEventListener('pointermove', mv);
                btn.removeEventListener('pointerup', end);
                btn.removeEventListener('pointercancel', end);
                page.classList.remove('is-target');
                if (!ghost) { return; }
                ghost.remove();
                var stop = function(c) { c.stopImmediatePropagation(); };
                btn.addEventListener('click', stop, true);
                setTimeout(function() { btn.removeEventListener('click', stop, true); }, 0);
                var r = m.type === 'pointerup' && over(m);
                if (r) { drop((m.clientX - r.left) / scale(), (m.clientY - r.top) / scale()); }
            }
            btn.addEventListener('pointermove', mv);
            btn.addEventListener('pointerup', end);
            btn.addEventListener('pointercancel', end);
        });
    }
    function drop(key, e, x, y) {
        var p = snap(key, e, Math.max(0, Math.min(x - e.w / 2, S.pw - e.w)), y);
        guides = [];
        move(e, p[0], p[1]);
    }
    /* Puts an element with its middle under the pointer. */
    function place(key, x, y) {
        remember();
        var e = S.elements[key];
        e.on = 1;
        sel = key;
        e.w = Math.min(e.w, S.pw);
        if (!isImg(key) && !e.text) { e.text = root.getAttribute('data-new'); }
        drop(key, e, x, y - (isImg(key) ? 12 : e.size * 0.24));
        panel(); draw();
        say(S.labels[key]);
    }
    /* A variable dropped on the page becomes a text of its own. */
    function placeVar(v, x, y) {
        var free = SLOTS.filter(function(k) { return !S.elements[k].on; })[0];
        if (!free) { say(root.getAttribute('data-full')); return; }
        remember();
        var e = S.elements[free];
        e.text = v; e.size = 12; e.align = 'C'; e.bold = 0; e.w = 80; e.on = 1;
        sel = free;
        drop(free, e, x, y - 3);
        panel(); draw();
        say(S.labels[free] + ': ' + v);
    }
    /* Pulls the element to the middle of the page and to the edges and middles of the others. */
    function snap(key, e, x, y) {
        var near = 1.6, best = near, gx = null, vs = [S.pw / 2], hs = [];
        Object.keys(S.elements).forEach(function(k) {
            var o = S.elements[k];
            if (k !== key && o.on) { vs.push(o.x, o.x + o.w / 2, o.x + o.w); hs.push(o.y); }
        });
        var nx = x, ny = y;
        vs.forEach(function(v) {
            [0, e.w / 2, e.w].forEach(function(off) {
                var d = Math.abs(x + off - v) - (v === S.pw / 2 && off === e.w / 2 ? 1 : 0);
                if (d < best) { best = d; nx = v - off; gx = v; }
            });
        });
        guides = gx === null ? [] : [['v', gx]];
        best = near;
        var gy = null;
        hs.forEach(function(h) { var d = Math.abs(y - h); if (d < best) { best = d; ny = h; gy = h; } });
        if (gy !== null) { guides.push(['h', gy]); }
        return [nx, ny];
    }
    function move(e, x, y) {
        e.x = Math.round(Math.max(0, Math.min(S.pw - 5, x)) * 2) / 2;
        e.y = Math.round(Math.max(0, Math.min(S.ph - 5, y)) * 2) / 2;
        dirty = true;
    }
    page.addEventListener('pointerdown', function(ev) {
        var n = ev.target.closest('.nvc__el');
        if (!n) { return; }
        ev.preventDefault();
        pick(n.dataset.key);
        var e = S.elements[sel], k = scale(), sx = ev.clientX, sy = ev.clientY, ox = e.x, oy = e.y, ow = e.w, moved = false;
        var sizing = ev.target.classList.contains('nvc__handle');
        page.setPointerCapture(ev.pointerId);
        function mv(m) {
            if (!moved) {
                if (Math.abs(m.clientX - sx) + Math.abs(m.clientY - sy) < 3) { return; }
                moved = true;
                remember();
            }
            var dx = (m.clientX - sx) / k, dy = (m.clientY - sy) / k;
            if (sizing) {
                e.w = Math.round(Math.max(5, Math.min(S.pw - e.x, ow + dx)) * 2) / 2;
                dirty = true;
            } else {
                var p = m.altKey ? [ox + dx, oy + dy] : snap(sel, e, ox + dx, oy + dy);
                move(e, p[0], p[1]);
            }
            panel(); draw();
        }
        function up() { guides = []; draw(); page.removeEventListener('pointermove', mv); page.removeEventListener('pointerup', up); page.removeEventListener('pointercancel', up); }
        page.addEventListener('pointermove', mv);
        page.addEventListener('pointerup', up);
        page.addEventListener('pointercancel', up);
    });
    page.addEventListener('keydown', function(ev) {
        var d = {ArrowLeft: [-1, 0], ArrowRight: [1, 0], ArrowUp: [0, -1], ArrowDown: [0, 1]}[ev.key];
        var n = ev.target.closest('.nvc__el');
        if (!d || !n) { return; }
        ev.preventDefault();
        remember();
        sel = n.dataset.key;
        move(S.elements[sel], S.elements[sel].x + d[0], S.elements[sel].y + d[1]);
        panel(); draw();
        page.querySelector('[data-key="' + sel + '"]').focus();
    });
    form.querySelectorAll('input[type=file]').forEach(function(f) {
        f.addEventListener('change', function() {
            if (f.files[0]) { S.images[f.name] = URL.createObjectURL(f.files[0]); dirty = true; draw(); }
        });
    });
    form.addEventListener('submit', function() { $('nvc-layout').value = JSON.stringify(S.elements); dirty = false; });
    $('nvc-undo').addEventListener('click', undo);
    root.addEventListener('keydown', function(ev) {
        if ((ev.ctrlKey || ev.metaKey) && ev.key.toLowerCase() === 'z' && !/^(INPUT|TEXTAREA)$/.test(ev.target.tagName)) { ev.preventDefault(); undo(); }
        if (ev.key === 'Delete' && ev.target.closest('.nvc__el')) { remember(); S.elements[sel].on = 0; dirty = true; panel(); draw(); }
    });
    window.addEventListener('beforeunload', function(ev) { if (dirty) { ev.preventDefault(); } });
    window.addEventListener('resize', draw);
    panel();
    draw();
})();
