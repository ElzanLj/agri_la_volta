/*
 * The only script of the public site. Everything it does is an addition: without it the pages scroll, link to the
 * photographs and send real forms. It reads "data-*" attributes, builds with createElement and textContent only,
 * calls nothing outside the site and stores nothing.
 */
(function () {
    'use strict';

    var doc = document;
    var root = doc.documentElement;
    var reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    var wide = window.matchMedia('(min-width: 901px)');

    root.classList.add('js');

    function all(selector, context) {
        return Array.prototype.slice.call((context || doc).querySelectorAll(selector));
    }

    function make(tag, attributes, text) {
        var element = doc.createElement(tag);
        Object.keys(attributes || {}).forEach(function (name) {
            element.setAttribute(name, attributes[name]);
        });
        if (text) {
            element.textContent = text;
        }
        return element;
    }

    /* Menu */
    var menu = doc.getElementById('menu');
    var opener = doc.querySelector('[data-menu-open]');
    if (menu && opener) {
        var setMenu = function (open) {
            menu.classList.toggle('is-open', open);
            opener.setAttribute('aria-expanded', open ? 'true' : 'false');
            if (open) {
                window.setTimeout(function () { menu.querySelector('a').focus(); }, 50);
            }
        };
        opener.setAttribute('aria-expanded', 'false');
        opener.setAttribute('role', 'button');
        opener.addEventListener('click', function (event) {
            event.preventDefault();
            setMenu(true);
        });
        menu.addEventListener('click', function (event) {
            var link = event.target.closest('a');
            if (!link) {
                return;
            }
            if (link.hasAttribute('data-menu-close')) {
                event.preventDefault();
                setMenu(false);
                opener.focus();
            } else {
                setMenu(false);
            }
        });
        doc.addEventListener('keydown', function (event) {
            if (!menu.classList.contains('is-open')) {
                return;
            }
            if (event.key === 'Escape') {
                setMenu(false);
                opener.focus();
            } else if (event.key === 'Tab') {
                var links = all('a', menu);
                var edge = event.shiftKey ? links[0] : links[links.length - 1];
                if (doc.activeElement === edge) {
                    event.preventDefault();
                    (event.shiftKey ? links[links.length - 1] : links[0]).focus();
                }
            }
        });
        doc.addEventListener('click', function (event) {
            if (menu.classList.contains('is-open') && !menu.contains(event.target) && !opener.contains(event.target)) {
                setMenu(false);
            }
        });
    }

    /* Video of the opening: asked for only on wide screens, with movement allowed and no data saving */
    var background = doc.querySelector('video[data-background]');
    if (background && !reduced && wide.matches && !(navigator.connection && navigator.connection.saveData)) {
        var stop = doc.querySelector('[data-video-pause]');
        var pauseLabel = stop.textContent;
        background.muted = true;
        background.src = background.getAttribute('data-background');
        background.hidden = false;
        stop.hidden = false;
        var playing = background.play();
        if (playing) {
            playing.catch(function () { stop.textContent = stop.getAttribute('data-resume'); });
        }
        stop.addEventListener('click', function () {
            if (background.paused) {
                background.play();
                stop.textContent = pauseLabel;
            } else {
                background.pause();
                stop.textContent = stop.getAttribute('data-resume');
            }
        });
    }

    /* "Guarda il video": the file is a link; with the script it opens over the page */
    var labelsVideo = doc.querySelector('[data-viewer]');
    all('a[data-video]').forEach(function (link) {
        if (!labelsVideo || typeof window.HTMLDialogElement !== 'function') {
            return;
        }
        link.addEventListener('click', function (event) {
            event.preventDefault();
            var box = make('dialog', { 'class': 'viewer', 'aria-label': link.getAttribute('data-video') });
            var close = make('button', { type: 'button', 'class': 'line-link' }, labelsVideo.getAttribute('data-close'));
            var film = make('video', { src: link.getAttribute('href'), controls: '', playsinline: '', 'aria-label': link.getAttribute('data-video') });
            box.append(close, film);
            doc.body.appendChild(box);
            close.addEventListener('click', function () { box.close(); });
            box.addEventListener('close', function () {
                film.pause();
                box.remove();
                link.focus();
            });
            box.showModal();
            film.play();
        });
    });

    /* Dates and people: a calendar and two buttons that write into the real fields of the forms */
    var lang = root.lang || 'it';
    var iso = function (date) {
        return date.getUTCFullYear() + '-' + ('0' + (date.getUTCMonth() + 1)).slice(-2) + '-' + ('0' + date.getUTCDate()).slice(-2);
    };
    var parse = function (value) {
        var parts = /^(\d{4})-(\d{2})-(\d{2})$/.exec(value || '');
        return parts ? new Date(Date.UTC(+parts[1], parts[2] - 1, +parts[3])) : null;
    };
    var written = function (date, options) {
        options.timeZone = 'UTC';
        return new Intl.DateTimeFormat(lang, options).format(date);
    };
    var day = 86400000;

    all('[data-stay]').forEach(function (stay) {
        all('[data-counter] select', stay).forEach(function (select) {
            var name = stay.querySelector('label[for="' + select.id + '"]').textContent.trim();
            var row = make('div', { 'class': 'counter' });
            select.parentNode.insertBefore(row, select);
            [[-1, '−'], [1, '+']].forEach(function (step) {
                var button = make('button', { type: 'button', 'class': 'round', 'aria-label': step[1] + ' ' + name }, step[1]);
                button.addEventListener('click', function () {
                    var index = Math.min(select.options.length - 1, Math.max(0, select.selectedIndex + step[0]));
                    if (index !== select.selectedIndex) {
                        select.selectedIndex = index;
                        select.dispatchEvent(new Event('change', { bubbles: true }));
                    }
                });
                row.appendChild(button);
            });
            row.insertBefore(select, row.lastChild);
        });

        var ages = stay.querySelector('[data-ages]');
        var children = stay.querySelector('select[name="children"]');
        if (ages && children) {
            var showAges = function () {
                ages.hidden = children.value === '0' && !ages.querySelector('input').value;
            };
            children.addEventListener('change', showAges);
            showAges();
        }

        var dates = stay.querySelector('[data-dates]');
        var from = stay.querySelector('input[name="check_in"]');
        var to = stay.querySelector('input[name="check_out"]');
        if (!dates || !from || !to || !window.Intl) {
            return;
        }
        var min = parse(from.min) || parse(iso(new Date()));
        var focused = parse(from.value) || min;
        var calendar = make('div', { 'class': 'calendar', role: 'group', 'aria-label': dates.getAttribute('data-label') });
        var head = make('div', { 'class': 'calendar-head' });
        var previous = make('button', { type: 'button', 'class': 'arrow', 'aria-label': dates.getAttribute('data-previous') }, '‹');
        var next = make('button', { type: 'button', 'class': 'arrow', 'aria-label': dates.getAttribute('data-following') }, '›');
        var month = make('span', { 'aria-live': 'polite' });
        var grid = make('div', { 'class': 'calendar-grid' });
        var chosen = make('p', { 'class': 'calendar-chosen', 'aria-live': 'polite' });
        head.append(previous, month, next);
        calendar.append(head, grid, chosen);
        dates.parentNode.insertBefore(calendar, dates.nextSibling);

        var draw = function (keepFocus) {
            var first = new Date(Date.UTC(focused.getUTCFullYear(), focused.getUTCMonth(), 1));
            var days = new Date(Date.UTC(first.getUTCFullYear(), first.getUTCMonth() + 1, 0)).getUTCDate();
            var blank = (first.getUTCDay() + 6) % 7;
            var start = parse(from.value);
            var end = parse(to.value);
            month.textContent = written(first, { month: 'long', year: 'numeric' });
            previous.disabled = first <= min;
            grid.textContent = '';
            for (var w = 0; w < 7; w++) {
                grid.appendChild(make('span', { 'aria-hidden': 'true' }, written(new Date(Date.UTC(2024, 0, 1 + w)), { weekday: 'narrow' })));
            }
            for (var b = 0; b < blank; b++) {
                grid.appendChild(make('span'));
            }
            for (var d = 0; d < days; d++) {
                var date = new Date(first.getTime() + d * day);
                var value = iso(date);
                var picked = value === from.value || value === to.value;
                var button = make('button', {
                    type: 'button', 'class': 'day', 'data-day': value,
                    'aria-label': written(date, { weekday: 'long', day: 'numeric', month: 'long' }),
                    'aria-pressed': picked ? 'true' : 'false',
                    tabindex: value === iso(focused) ? '0' : '-1'
                }, String(d + 1));
                if (start && end && date > start && date < end) {
                    button.classList.add('between');
                }
                if (date < min) {
                    button.disabled = true;
                }
                grid.appendChild(button);
            }
            chosen.textContent = [start, end].filter(Boolean).map(function (date) {
                return written(date, { day: 'numeric', month: 'long', year: 'numeric' });
            }).join(' → ');
            if (keepFocus) {
                var target = grid.querySelector('[data-day="' + iso(focused) + '"]');
                if (target) {
                    target.focus();
                }
            }
        };
        var move = function (date, keepFocus) {
            focused = date < min ? min : date;
            draw(keepFocus);
        };
        var shift = function (months) {
            move(new Date(Date.UTC(focused.getUTCFullYear(), focused.getUTCMonth() + months, 1)), false);
        };
        previous.addEventListener('click', function () { shift(-1); });
        next.addEventListener('click', function () { shift(1); });
        grid.addEventListener('click', function (event) {
            var button = event.target.closest('[data-day]');
            if (!button || button.disabled) {
                return;
            }
            var value = button.getAttribute('data-day');
            if (!from.value || to.value || value <= from.value) {
                from.value = value;
                to.value = '';
            } else {
                to.value = value;
            }
            move(parse(value), true);
        });
        grid.addEventListener('keydown', function (event) {
            var by = { ArrowLeft: -1, ArrowRight: 1, ArrowUp: -7, ArrowDown: 7 }[event.key];
            if (by) {
                event.preventDefault();
                move(new Date(focused.getTime() + by * day), true);
            }
        });
        [from, to].forEach(function (input) {
            input.addEventListener('change', function () {
                move(parse(input.value) || focused, false);
            });
        });
        draw(false);
    });

    /* Strips: arrows, progress bar, and the slow rolling of the gallery with its pause button */
    all('[data-strip]').forEach(function (section) {
        var track = section.querySelector('[data-track]');
        if (!track) {
            return;
        }
        var bar = section.querySelector('[data-progress]');
        var step = function () {
            var first = track.firstElementChild;
            return first ? first.getBoundingClientRect().width + 16 : track.clientWidth;
        };
        all('[data-prev], [data-next]', section).forEach(function (button) {
            button.hidden = false;
            button.addEventListener('click', function () {
                var by = button.hasAttribute('data-prev') ? -step() : step();
                if (section.classList.contains('pinned')) {
                    window.scrollBy({ top: by, behavior: reduced ? 'auto' : 'smooth' });
                } else {
                    track.scrollBy({ left: by, behavior: reduced ? 'auto' : 'smooth' });
                }
            });
        });
        if (bar) {
            bar.parentNode.hidden = false;
            var progress = function () {
                var total = track.scrollWidth - track.clientWidth;
                var part = total > 0 ? (track.scrollLeft + track.clientWidth) / track.scrollWidth : 1;
                bar.style.width = Math.round(part * 100) + '%';
            };
            track.addEventListener('scroll', progress, { passive: true });
            window.addEventListener('resize', progress);
            progress();
        }
        var pause = section.querySelector('[data-pause]');
        if (!pause || reduced) {
            return;
        }
        var originals = all(':scope > li', track);
        originals.forEach(function (item) {
            var copy = item.cloneNode(true);
            copy.setAttribute('aria-hidden', 'true');
            copy.setAttribute('inert', '');
            copy.setAttribute('data-copy', '');
            track.appendChild(copy);
        });
        var paused = false;
        var held = false;
        var last = 0;
        var position = 0;
        var label = pause.textContent;
        pause.hidden = false;
        track.classList.add('is-rolling');
        pause.addEventListener('click', function () {
            paused = !paused;
            pause.textContent = paused ? pause.getAttribute('data-resume') : label;
        });
        ['pointerenter', 'pointerdown', 'focusin', 'touchstart'].forEach(function (name) {
            track.addEventListener(name, function () { held = true; }, { passive: true });
        });
        ['pointerleave', 'focusout', 'touchend'].forEach(function (name) {
            track.addEventListener(name, function () { held = false; }, { passive: true });
        });
        var roll = function (time) {
            var width = track.children[originals.length] ? track.children[originals.length].offsetLeft - track.children[0].offsetLeft : 0;
            if (!paused && !held && last && width > 0) {
                if (Math.abs(track.scrollLeft - position) > 2) {
                    position = track.scrollLeft;
                }
                position += Math.min(time - last, 100) * 0.046;
                if (position >= width) {
                    position -= width;
                }
                track.scrollLeft = position;
            }
            last = time;
            window.requestAnimationFrame(roll);
        };
        window.requestAnimationFrame(roll);
    });

    /* Viewer of the photographs, in a <dialog> */
    var labels = doc.querySelector('[data-viewer]');
    if (labels && typeof window.HTMLDialogElement === 'function') {
        var dialog = make('dialog', { 'class': 'viewer', 'aria-label': labels.getAttribute('data-title') });
        var image = make('img', { alt: '' });
        var caption = make('p', { 'aria-live': 'polite' });
        var controls = make('div', { 'class': 'controls' });
        var previous = make('button', { type: 'button', 'class': 'arrow', 'aria-label': labels.getAttribute('data-previous') }, '‹');
        var next = make('button', { type: 'button', 'class': 'arrow', 'aria-label': labels.getAttribute('data-following') }, '›');
        var close = make('button', { type: 'button', 'class': 'line-link' }, labels.getAttribute('data-close'));
        var group = [];
        var index = 0;
        var show = function (i) {
            index = (i + group.length) % group.length;
            image.src = group[index].getAttribute('href');
            image.alt = group[index].getAttribute('data-alt') || '';
            caption.textContent = image.alt;
            previous.hidden = next.hidden = group.length < 2;
        };
        controls.append(previous, caption, next);
        dialog.append(close, image, controls);
        doc.body.appendChild(dialog);
        previous.addEventListener('click', function () { show(index - 1); });
        next.addEventListener('click', function () { show(index + 1); });
        close.addEventListener('click', function () { dialog.close(); });
        dialog.addEventListener('keydown', function (event) {
            if (event.key === 'ArrowLeft') {
                show(index - 1);
            } else if (event.key === 'ArrowRight') {
                show(index + 1);
            }
        });
        var start = null;
        dialog.addEventListener('pointerdown', function (event) { start = event.clientX; });
        dialog.addEventListener('pointerup', function (event) {
            if (start !== null && Math.abs(event.clientX - start) > 60) {
                show(index + (event.clientX < start ? 1 : -1));
            }
            start = null;
        });
        doc.addEventListener('click', function (event) {
            var link = event.target.closest('a[data-photo]');
            if (!link || event.ctrlKey || event.metaKey || event.shiftKey) {
                return;
            }
            event.preventDefault();
            var name = link.getAttribute('data-photo');
            group = all('a[data-photo="' + name + '"]').filter(function (a) { return !a.closest('[data-copy]'); });
            var wanted = group.map(function (a) { return a.getAttribute('href'); }).indexOf(link.getAttribute('href'));
            show(Math.max(0, wanted));
            dialog.showModal();
        });
    }

    /* Horizontal scene moved by the scroll of the page: wide screens, when it fits the height */
    var pins = all('[data-pin]');
    var placePins = function () {
        pins.forEach(function (section) {
            var pin = section.querySelector('.pin');
            var track = section.querySelector('[data-track]');
            section.classList.remove('pinned');
            section.style.height = '';
            if (!pin || !track || reduced || !wide.matches) {
                return;
            }
            var distance = track.scrollWidth - track.clientWidth;
            if (distance <= 0 || pin.offsetHeight > window.innerHeight - 40) {
                return;
            }
            var padding = section.offsetHeight - pin.offsetHeight;
            section.classList.add('pinned');
            section.style.height = (pin.offsetHeight + distance + padding) + 'px';
        });
        movePins();
    };
    var movePins = function () {
        pins.forEach(function (section) {
            if (!section.classList.contains('pinned')) {
                return;
            }
            var track = section.querySelector('[data-track]');
            var pin = section.querySelector('.pin');
            var travelled = pin.getBoundingClientRect().top - section.getBoundingClientRect().top - parseFloat(getComputedStyle(section).paddingTop);
            track.scrollLeft = Math.max(0, travelled);
        });
    };

    /* Words of the welcome sentence lighting up, and photographs moving more slowly than the page */
    var words = [];
    var parallax = reduced ? [] : all('[data-parallax]');
    if (!reduced) {
        all('[data-words] p').forEach(function (paragraph) {
            var parts = paragraph.textContent.split(' ');
            paragraph.textContent = '';
            parts.forEach(function (part, i) {
                var span = make('span', { 'class': 'word' }, part);
                paragraph.append(span, i < parts.length - 1 ? ' ' : '');
                words.push(span);
            });
        });
    }
    var onScroll = function () {
        var height = window.innerHeight;
        words.forEach(function (word) {
            word.classList.toggle('lit', word.getBoundingClientRect().top < height * 0.75);
        });
        parallax.forEach(function (section) {
            var box = section.getBoundingClientRect();
            var picture = section.querySelector('.cover');
            if (picture && box.bottom > 0 && box.top < height) {
                var part = (box.top + box.height / 2 - height / 2) / (height + box.height);
                picture.style.transform = 'translateY(' + Math.round(-part * 100) + 'px)';
            }
        });
        movePins();
    };
    window.addEventListener('scroll', onScroll, { passive: true });
    window.addEventListener('resize', placePins);
    window.addEventListener('load', placePins);
    placePins();
    onScroll();
}());
