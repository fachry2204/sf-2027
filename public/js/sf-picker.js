/* Rounded calendar for every date and month field. The input itself is unchanged (same value, name and
   events); only the popup is ours. Touch devices keep their own pickers, which suit fingers better. */
(function () {
    if (!window.matchMedia('(pointer: fine)').matches) return;

    var FIELD = 'input[type="date"], input[type="month"]';
    var box, field, view, year, month;
    document.documentElement.classList.add('sfp-on');

    var pad = function (n) { return String(n).padStart(2, '0'); };
    var iso = function (y, m, d) { return y + '-' + pad(m + 1) + (d ? '-' + pad(d) : ''); };
    var lang = function () { return document.documentElement.lang || 'id'; };
    var text = function (date, options) { return date.toLocaleDateString(lang(), options); };
    var word = function (id, en) { return lang().indexOf('id') === 0 ? id : en; };
    var monthOnly = function () { return field.getAttribute('type') === 'month'; };
    var allowed = function (value) {
        var min = field.getAttribute('min'), max = field.getAttribute('max');
        return !(min && value < min.slice(0, value.length)) && !(max && value > max.slice(0, value.length));
    };

    function button(label, className, action, name) {
        var node = document.createElement('button');
        node.type = 'button';
        node.className = className;
        node.textContent = label;
        if (name) node.setAttribute('aria-label', name);
        node.addEventListener('click', action);
        return node;
    }
    function row(className, children) {
        var node = document.createElement('div');
        node.className = className;
        node.append.apply(node, children);
        return node;
    }
    function set(value) {
        // The native setter, so React and Vue notice the change too.
        Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value').set.call(field, value);
        field.dispatchEvent(new Event('input', { bubbles: true }));
        field.dispatchEvent(new Event('change', { bubbles: true }));
        close(true);
    }
    function close(refocus) {
        if (!box) return;
        box.remove();
        box = null;
        if (refocus) field.focus({ preventScroll: true });
    }
    function choice(label, value, isChosen, action) {
        var node = button(label, 'sfp-item', action);
        if (isChosen) node.setAttribute('aria-pressed', 'true');
        if (value && !allowed(value)) node.disabled = true;
        return node;
    }
    function move(step) {
        if (view === 'days') {
            var next = new Date(year, month + step, 1);
            year = next.getFullYear(); month = next.getMonth();
        } else {
            year += step * (view === 'years' ? 12 : 1);
        }
        draw();
    }
    function draw() {
        var chosen = field.value, grid, label, i;
        var start = year - (year % 12);
        if (view === 'days') {
            label = text(new Date(year, month, 1), { month: 'long', year: 'numeric' });
            grid = row('sfp-grid sfp-days', []);
            for (i = 0; i < 7; i++) {
                var name = document.createElement('span');
                name.textContent = text(new Date(2024, 0, 1 + i), { weekday: 'short' }).slice(0, 3); // 1 Jan 2024 is a Monday
                grid.append(name);
            }
            for (i = (new Date(year, month, 1).getDay() + 6) % 7; i > 0; i--) grid.append(document.createElement('span'));
            var count = new Date(year, month + 1, 0).getDate();
            for (i = 1; i <= count; i++) {
                (function (day) {
                    var value = iso(year, month, day);
                    grid.append(choice(String(day), value, chosen === value, function () { set(value); }));
                })(i);
            }
        } else if (view === 'months') {
            label = String(year);
            grid = row('sfp-grid sfp-months', []);
            for (i = 0; i < 12; i++) {
                (function (m) {
                    var value = iso(year, m);
                    grid.append(choice(text(new Date(year, m, 1), { month: 'short' }), value, chosen.slice(0, 7) === value, function () {
                        if (monthOnly()) return set(value);
                        month = m; view = 'days'; draw();
                    }));
                })(i);
            }
        } else {
            label = start + ' – ' + (start + 11);
            grid = row('sfp-grid sfp-months', []);
            for (i = 0; i < 12; i++) {
                (function (y) {
                    grid.append(choice(String(y), String(y), chosen.slice(0, 4) === String(y), function () { year = y; view = 'months'; draw(); }));
                })(start + i);
            }
        }
        var now = new Date();
        box.replaceChildren(
            row('sfp-top', [
                button('‹', 'sfp-arrow', function () { move(-1); }, word('Sebelumnya', 'Previous')),
                button(label, 'sfp-label', function () { view = view === 'days' ? 'months' : 'years'; draw(); }),
                button('›', 'sfp-arrow', function () { move(1); }, word('Berikutnya', 'Next'))
            ]),
            grid,
            row('sfp-foot', [
                button(word('Hapus', 'Clear'), 'sfp-link', function () { set(''); }),
                button(monthOnly() ? word('Bulan ini', 'This month') : word('Hari ini', 'Today'), 'sfp-link', function () {
                    var value = iso(now.getFullYear(), now.getMonth(), monthOnly() ? 0 : now.getDate());
                    if (allowed(value)) set(value);
                })
            ])
        );
        place();
        box.querySelector('.sfp-label').focus({ preventScroll: true });
    }
    function place() {
        var at = field.getBoundingClientRect(), width = box.offsetWidth, height = box.offsetHeight;
        var below = at.bottom + 6;
        box.style.left = Math.max(8, Math.min(at.left, document.documentElement.clientWidth - width - 8)) + 'px';
        box.style.top = (below + height > innerHeight && at.top - height - 6 > 0 ? at.top - height - 6 : below) + 'px';
    }
    function open(input) {
        close();
        if (input.disabled || input.readOnly) return;
        field = input;
        var parts = /^(\d{4})-(\d{2})/.exec(field.value), now = new Date();
        year = parts ? Number(parts[1]) : now.getFullYear();
        month = parts ? Number(parts[2]) - 1 : now.getMonth();
        view = monthOnly() ? 'months' : 'days';
        box = document.createElement('div');
        box.className = 'sfp';
        box.setAttribute('role', 'dialog');
        box.setAttribute('aria-label', monthOnly() ? word('Pilih bulan', 'Choose month') : word('Pilih tanggal', 'Choose date'));
        // Inside a Bootstrap modal the popup must live in the modal, or its focus trap blocks it.
        (field.closest('.modal') || document.body).append(box);
        draw();
    }

    document.addEventListener('click', function (event) {
        var input = event.target.closest && event.target.closest(FIELD);
        if (input) {
            event.preventDefault();
            open(input);
        } else if (box && !event.composedPath().includes(box)) {
            close();
        }
    });
    document.addEventListener('keydown', function (event) {
        if (box && event.key === 'Escape') {
            event.stopPropagation();
            close(true);
        } else if (event.target.matches && event.target.matches(FIELD) && (event.key === ' ' || (event.altKey && event.key === 'ArrowDown'))) {
            event.preventDefault();
            open(event.target);
        }
    }, true);
    window.addEventListener('resize', function () { close(); });
    document.addEventListener('scroll', function () { if (box) place(); }, true);
})();
