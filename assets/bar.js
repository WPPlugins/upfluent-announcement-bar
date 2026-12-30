/**
 * UpFluent Announcement Bar: moves the bar that shows, and runs what is in it:
 * scrolling, countdown, coupon, free shipping message and close button. Which
 * announcement shows is decided before this, by the server and pick.js.
 *
 * The bar is printed by the server and readable without this script. Here the
 * list of messages is repeated until it is wider than the bar, and the CSS
 * animation slides it by one list width, so it loops without a jump. Visitors
 * who ask their device for less motion get the still bar.
 *
 * A theme header that is fixed to the top of the window would sit on top of
 * the bar. With such a header the bar is fixed to the top as well and the
 * header is kept right below it, so both stay in view while the page scrolls.
 *
 * window.upfluentAbBar.setUp(bar) is also called by the settings screen, for
 * its live preview.
 */
(function () {
    'use strict';

    const CLOSED_KEY = 'upfluent_ab_closed';
    const TIMERS_KEY = 'upfluent_ab_timers';
    const CLOSED_KEPT_COUNT = 30;
    const RESIZE_WAIT_MS = 150;
    const CART_WAIT_MS = 300;
    const COPIED_SHOWN_MS = 2000;
    const SECOND_MS = 1000;
    const MINUTE_MS = 60 * SECOND_MS;
    const DAY_SECONDS = 86400;
    // The bar on the page; one shows at a time.
    let active = null;
    const lessMotion = window.matchMedia('(prefers-reduced-motion: reduce)');

    function start(bar) {
        const view = bar.querySelector('.upfluent-ab-view');
        const track = bar.querySelector('.upfluent-ab-track');
        const group = track && track.querySelector('.upfluent-ab-group');
        if (!view || !group) return;

        track.querySelectorAll('[data-clone]').forEach((clone) => clone.remove());
        bar.classList.remove('is-scrolling');

        const count = group.querySelectorAll(':scope > :not([hidden])').length;
        const wanted = count > 1 || (count === 1 && bar.getAttribute('data-upfluent-ab') === 'always');
        if (!wanted || lessMotion.matches || bar.hidden) return;

        bar.classList.add('is-scrolling');
        const width = group.getBoundingClientRect().width;
        const speed = parseFloat(bar.getAttribute('data-speed')) || 70;
        if (!width) {
            bar.classList.remove('is-scrolling');
            return;
        }
        // Enough copies to fill the bar while the first list slides out of view.
        const copies = Math.ceil(view.clientWidth / width);
        for (let i = 0; i < copies; i++) {
            const clone = group.cloneNode(true);
            clone.setAttribute('data-clone', '');
            clone.setAttribute('aria-hidden', 'true');
            clone.querySelectorAll('a').forEach((link) => link.setAttribute('tabindex', '-1'));
            track.appendChild(clone);
        }
        bar.style.setProperty('--upfluent-ab-shift', width + 'px');
        bar.style.setProperty('--upfluent-ab-duration', (width / speed).toFixed(2) + 's');
    }

    // Fixed headers kept below the bar: element => its own margin-top and top, and how far it is moved now.
    const moved = new Map();
    // A fixed element taller than this share of the window is an overlay or drawer, not a header;
    // one narrower than the other share is a button or badge.
    const HEADER_MAX_HEIGHT_SHARE = 0.6;
    const HEADER_MIN_WIDTH_SHARE = 0.5;
    const SAMPLE_POINTS = [0.05, 0.25, 0.5, 0.75, 0.95];
    const DEFAULT_LAYER = 1000;
    // Holds the bar's place in the page while the bar itself is fixed to the top of the window.
    let space = null;
    let frame = 0;

    function fixedParent(el, bar) {
        for (let node = el; node && node !== document.body; node = node.parentElement) {
            if (node === bar || node.id === 'wpadminbar') return null;
            if (window.getComputedStyle(node).position === 'fixed') return node;
        }
        return null;
    }

    /** Fixed headers in the strip at the top of the page, where the bar is or would stay. */
    function findHeaders(bar, pageTop, height) {
        const width = window.innerWidth;
        // The middle of the strip and its last pixel row: a header can start part-way down it.
        const points = [];
        SAMPLE_POINTS.forEach((share) => {
            points.push([width * share, pageTop + height / 2], [width * share, pageTop + height - 1]);
        });
        points.forEach(([x, y]) => {
            document.elementsFromPoint(x, y).forEach((el) => {
                const fixed = fixedParent(el, bar);
                if (!fixed || moved.has(fixed)) return;
                const box = fixed.getBoundingClientRect();
                if (box.height > window.innerHeight * HEADER_MAX_HEIGHT_SHARE || box.width < width * HEADER_MIN_WIDTH_SHARE) return;
                const style = window.getComputedStyle(fixed);
                moved.set(fixed, {
                    inline: fixed.style.getPropertyValue('margin-top'),
                    priority: fixed.style.getPropertyPriority('margin-top'),
                    own: parseFloat(style.marginTop) || 0,
                    top: box.top,
                    layer: parseInt(style.zIndex, 10),
                    shift: 0,
                });
            });
        });
    }

    /** Fixes the bar to the top of the window, so it stays there together with a fixed header. */
    function pin(bar, pageTop, height) {
        if (!space) {
            space = document.createElement('div');
            space.className = 'upfluent-ab-space';
            space.setAttribute('aria-hidden', 'true');
            bar.after(space);
            let layer = DEFAULT_LAYER;
            moved.forEach((before) => {
                if (!Number.isNaN(before.layer)) layer = Math.max(layer, before.layer + 1);
            });
            bar.style.setProperty('--upfluent-ab-layer', String(layer));
            bar.classList.add('is-pinned');
        }
        space.hidden = bar.hidden;
        space.style.height = height + 'px';
        bar.style.setProperty('--upfluent-ab-top', pageTop + 'px');
    }

    /**
     * A header fixed to the top of the window would cover the bar. With such a
     * header the bar is fixed there too, and the header is kept right below it.
     */
    function placeHeaders() {
        frame = 0;
        const bar = active;
        if (!bar || document.body.classList.contains('wp-admin')) return; // not for the settings screen's preview
        const adminBar = document.getElementById('wpadminbar');
        // Where the page starts in the window: under the admin bar while that is in view.
        const pageTop = Math.max(adminBar ? adminBar.getBoundingClientRect().bottom : 0, 0);
        const height = bar.hidden ? 0 : bar.offsetHeight;
        if (height) findHeaders(bar, pageTop, height);
        if (!moved.size) return;
        pin(bar, pageTop, height);
        const bottom = pageTop + height;
        moved.forEach((before, header) => {
            // Where the header sits without the move. It keeps its own gap from the top of the
            // page (a floating header), now measured from the bottom of the bar.
            // Read from its style, not its position: the header may be mid-animation.
            const styleTop = parseFloat(window.getComputedStyle(header).top);
            const ownTop = Number.isNaN(styleTop) ? before.top : styleTop + before.own;
            const shift = height ? Math.max(0, bottom - ownTop + Math.max(0, ownTop - pageTop)) : 0;
            if (shift === before.shift) return;
            before.shift = shift;
            if (shift > 0) {
                header.style.setProperty('margin-top', (before.own + shift) + 'px', 'important');
            } else if (before.inline) {
                header.style.setProperty('margin-top', before.inline, before.priority);
            } else {
                header.style.removeProperty('margin-top');
            }
        });
    }

    function queuePlaceHeaders() {
        if (!frame) frame = window.requestAnimationFrame(placeHeaders);
    }

    function hide(bar) {
        bar.hidden = true;
        queuePlaceHeaders();
    }

    /* ── Close button ── */

    function setUpClose(bar, isPreview) {
        const close = bar.querySelector('.upfluent-ab-dismiss');
        if (!close) return;
        close.addEventListener('click', () => {
            hide(bar);
            if (isPreview) return; // the owner trying it out is not a visitor closing it
            try {
                const closed = (window.localStorage.getItem(CLOSED_KEY) || '').split(',').filter(Boolean);
                closed.push(bar.getAttribute('data-key') || '');
                window.localStorage.setItem(CLOSED_KEY, closed.slice(-CLOSED_KEPT_COUNT).join(','));
            } catch (e) {
                // Storage blocked: the bar is closed for this page view only.
            }
        });
    }

    /* ── Keyboard ── */

    /** A link can have scrolled out of view when the keyboard reaches it: stop at the start and bring it in. */
    function setUpFocus(bar) {
        const view = bar.querySelector('.upfluent-ab-view');
        if (!view) return;
        view.addEventListener('focusin', (event) => {
            if (!bar.classList.contains('is-scrolling') || !event.target.matches(':focus-visible')) return;
            view.classList.add('is-held');
            view.scrollLeft = 0;
            const box = event.target.getBoundingClientRect();
            const frameBox = view.getBoundingClientRect();
            view.scrollLeft = box.left - frameBox.left - Math.max(0, (frameBox.width - box.width) / 2);
        });
        view.addEventListener('focusout', () => {
            view.classList.remove('is-held');
            view.scrollLeft = 0;
        });
    }

    /* ── Countdown ── */

    /** When a visitor's own countdown ends; it starts the first time they see it. */
    function visitorEnd(key, minutes) {
        const end = Date.now() + minutes * MINUTE_MS;
        try {
            const timers = JSON.parse(window.localStorage.getItem(TIMERS_KEY) || '{}');
            if (timers[key]) return timers[key];
            timers[key] = end;
            window.localStorage.setItem(TIMERS_KEY, JSON.stringify(timers));
        } catch (e) {
            // Storage blocked: it starts again on every page.
        }
        return end;
    }

    function setUpCountdown(bar, isPreview) {
        const box = bar.querySelector('.upfluent-ab-countdown');
        if (!box) return;
        const time = box.querySelector('.upfluent-ab-time');
        const minutes = Number(box.getAttribute('data-minutes'));
        const at = Number(box.getAttribute('data-at')) * SECOND_MS;
        const end = at || (isPreview ? Date.now() + minutes * MINUTE_MS : visitorEnd(box.getAttribute('data-timer'), minutes));
        const two = (number) => String(number).padStart(2, '0');
        let timer = 0;

        function tick() {
            if (!bar.isConnected) {
                window.clearInterval(timer);
                return;
            }
            const left = Math.ceil((end - Date.now()) / SECOND_MS);
            if (left > 0) {
                const days = Math.floor(left / DAY_SECONDS);
                time.textContent = (days ? days + box.getAttribute('data-days') + ' ' : '')
                    + two(Math.floor(left / 3600) % 24) + ':' + two(Math.floor(left / 60) % 60) + ':' + two(left % 60);
                return;
            }
            window.clearInterval(timer);
            const done = box.getAttribute('data-done');
            if (done || isPreview) {
                box.setAttribute('role', 'status'); // read out by screen readers, once
                box.textContent = done;
                box.hidden = !done;
            } else {
                hide(bar);
            }
        }
        box.hidden = false;
        timer = window.setInterval(tick, SECOND_MS);
        tick();
    }

    /* ── Coupon ── */

    function copy(text) {
        if (navigator.clipboard && window.isSecureContext) return navigator.clipboard.writeText(text);
        // Without https the clipboard is only reachable through a selected field.
        const field = document.createElement('textarea');
        field.value = text;
        field.setAttribute('readonly', '');
        field.style.cssText = 'position:fixed;top:0;opacity:0';
        document.body.appendChild(field);
        field.select();
        const copied = document.execCommand('copy');
        field.remove();
        return copied ? Promise.resolve() : Promise.reject(new Error('copy'));
    }

    function setUpCoupon(bar) {
        const button = bar.querySelector('.upfluent-ab-code');
        if (!button) return;
        const text = button.querySelector('span');
        const said = bar.querySelector('.upfluent-ab-said');
        const code = button.getAttribute('data-code');
        const copied = button.getAttribute('data-copied');
        let timer = 0;
        button.addEventListener('click', () => {
            copy(code).then(() => {
                button.style.minWidth = button.offsetWidth + 'px';
                text.textContent = copied;
                said.textContent = copied;
                window.clearTimeout(timer);
                timer = window.setTimeout(() => {
                    text.textContent = code;
                    said.textContent = '';
                }, COPIED_SHOWN_MS);
            }).catch(() => {
                // Not allowed to copy: select the code, so the visitor can.
                window.getSelection().selectAllChildren(text);
            });
        });
    }

    /* ── Free shipping ── */

    // Both stores' own events after a cart change. FluentCart (2.3.5) sends them on window;
    // WooCommerce's blocks send them on body, and on window when a quantity or coupon changes in the cart; its classic pages
    // go through jQuery.
    const FLUENTCART_EVENTS = ['fluentCartNotifyCartDrawerItemChanged', 'fluentCartFragmentsReplaced', 'fluentCartNotifySummaryViewUpdated', 'fluentCartNotifyCouponApplied', 'fluentCartNotifyCouponRemoved'];
    const WOO_BLOCK_EVENTS = ['wc-blocks_added_to_cart', 'wc-blocks_removed_from_cart'];
    const WOO_BLOCK_CART_EVENT = 'wc-blocks_store_sync_required';
    const WOO_EVENTS = 'added_to_cart removed_from_cart updated_wc_div updated_cart_totals updated_checkout';

    function setUpShipping(bar) {
        const url = bar.getAttribute('data-shipping-url');
        if (!url) return;
        let timer = 0;
        let latest = 0;

        function show(data) {
            const isHidden = data.state === 'hidden';
            const changed = Array.from(bar.querySelectorAll('[data-shipping]')).filter((item) => {
                const isSame = item.hidden === isHidden && (isHidden || item.textContent === data.text);
                item.hidden = isHidden;
                item.firstElementChild.textContent = data.text || '';
                return !isSame;
            });
            bar.classList.toggle('has-progress', !isHidden && data.state !== 'intro');
            bar.querySelector('.upfluent-ab-progress i').style.width = (data.progress || 0) + '%';
            const view = bar.querySelector('.upfluent-ab-view');
            view.hidden = !view.querySelector('.upfluent-ab-group:not([data-clone]) > :not([hidden])');
            const isEmpty = view.hidden && !bar.querySelector('.upfluent-ab-extras');
            bar.classList.toggle('upfluent-ab--waiting', isEmpty);
            if (changed.length) start(bar);
            queuePlaceHeaders();
            // Nothing to say: pick.js shows the next announcement that fits, if there is one.
            if (isEmpty) document.dispatchEvent(new CustomEvent('upfluent-ab:empty', { detail: bar }));
        }

        function load() {
            if (bar.hidden) return; // closed, or another announcement took its place
            const mine = ++latest;
            fetch(url + '?action=upfluent_ab_shipping&id=' + encodeURIComponent(bar.getAttribute('data-id')), { credentials: 'same-origin', cache: 'no-store' })
                .then((response) => (response.ok ? response.json() : null))
                .then((data) => { if (data && mine === latest) show(data); })
                .catch(() => {}); // Offline or blocked: the bar goes on without this message.
        }

        function refresh() {
            window.clearTimeout(timer);
            timer = window.setTimeout(load, CART_WAIT_MS);
        }

        FLUENTCART_EVENTS.forEach((name) => window.addEventListener(name, refresh));
        window.addEventListener(WOO_BLOCK_CART_EVENT, refresh);
        WOO_BLOCK_EVENTS.forEach((name) => document.body.addEventListener(name, refresh));
        if (window.jQuery) window.jQuery(document.body).on(WOO_EVENTS, refresh);
        load();
    }

    /* ── Start ── */

    function setUp(bar, isPreview) {
        if (active === bar) return;
        active = bar;
        setUpClose(bar, isPreview === true);
        setUpFocus(bar);
        setUpCountdown(bar, isPreview === true);
        setUpCoupon(bar);
        setUpShipping(bar);
        start(bar);
        queuePlaceHeaders();
    }

    function startAll() {
        if (active) start(active);
        queuePlaceHeaders(); // the bar's height can change with its text
    }

    function boot() {
        const shown = document.querySelector('[data-upfluent-ab]:not([hidden])');
        if (shown) setUp(shown);
        // Chosen later, when the site had to be asked for it (pick.js).
        document.addEventListener('upfluent-ab:show', (event) => setUp(event.detail));

        // The list's width changes with the window and when web fonts arrive.
        let timer = 0;
        let lastWidth = window.innerWidth;
        window.addEventListener('resize', () => {
            if (window.innerWidth === lastWidth) return;
            lastWidth = window.innerWidth;
            window.clearTimeout(timer);
            timer = window.setTimeout(startAll, RESIZE_WAIT_MS);
        });
        if (document.fonts && document.fonts.ready) {
            document.fonts.ready.then(startAll);
        }
        lessMotion.addEventListener('change', startAll);

        placeHeaders();
        window.addEventListener('scroll', queuePlaceHeaders, { passive: true });
        window.addEventListener('resize', queuePlaceHeaders);
        window.addEventListener('load', queuePlaceHeaders);
    }

    window.upfluentAbBar = { setUp: setUp };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', boot);
    } else {
        boot();
    }
})();
