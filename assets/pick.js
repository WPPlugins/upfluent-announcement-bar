/**
 * UpFluent Announcement Bar: chooses which announcement this visitor sees.
 *
 * Printed inline right after the bars (Bar::printBar), so the choice is made
 * before the page paints. The page may come from a cache and be the same for
 * everyone; what differs per visitor (the clock, new or returning, device,
 * campaign link, closed before) is checked here. The first one that fits shows.
 *
 * A <template> is the place of an announcement that is not in the page, because
 * it is for some FluentCRM contacts only or has not started. When its turn comes
 * the site is asked for it. Answers are kept in the tab for a while, so the next
 * page doesn't ask again.
 */
(function () {
    'use strict';

    const config = window.upfluentAbPick;
    const PHONE = '(max-width: 767px)';
    const ANSWERS_KEEP_MS = 10 * 60 * 1000;
    const nodes = Array.from(document.querySelectorAll('[data-upfluent-ab-rules], [data-upfluent-ab][hidden]'));

    // Storage can be blocked: then every visit counts as a new one.
    function read(storage, key) {
        try {
            return window[storage].getItem('upfluent_ab_' + key) || '';
        } catch (e) {
            return '';
        }
    }
    function write(storage, key, value) {
        try {
            window[storage].setItem('upfluent_ab_' + key, value);
        } catch (e) {
            // Nothing to do: see read().
        }
    }

    // Returning: seen before this visit. A visit lasts as long as the tab.
    let visit = read('sessionStorage', 'visit');
    if (!visit) {
        visit = read('localStorage', 'seen') ? 'returning' : 'new';
        write('sessionStorage', 'visit', visit);
        write('localStorage', 'seen', '1');
    }

    // The utm_ values of the link the visitor came in with, kept for the visit.
    const arrived = [];
    new URLSearchParams(window.location.search).forEach((value, key) => {
        if (key.toLowerCase().startsWith('utm_') && value) arrived.push(value.toLowerCase());
    });
    if (arrived.length) write('sessionStorage', 'campaign', arrived.join('\n'));
    const campaign = arrived.length ? arrived : read('sessionStorage', 'campaign').split('\n');

    let shown = null; // { node, bar }
    const empty = []; // nodes whose bar turned out to have nothing to say
    let answers = {};
    try {
        const kept = JSON.parse(read('sessionStorage', 'answers') || '{}');
        if (kept.seal === config.seal && kept.until > Date.now()) answers = kept.html;
    } catch (e) {
        answers = {};
    }

    function timerIsOver(key) {
        try {
            const end = JSON.parse(read('localStorage', 'timers') || '{}')[key];
            return !!end && end <= Date.now();
        } catch (e) {
            return false;
        }
    }

    function fits(node) {
        const rules = JSON.parse(node.getAttribute('data-upfluent-ab-rules') || '{}');
        const now = Date.now() / 1000;
        return !(rules.start > now)
            && !(rules.end <= now)
            && (!rules.visit || rules.visit === visit)
            && (!rules.device || (rules.device === 'phone') === window.matchMedia(PHONE).matches)
            && (!rules.campaign || campaign.includes(rules.campaign))
            && (!rules.closed || !read('localStorage', 'closed').split(',').includes(rules.closed))
            && (!rules.timer || !timerIsOver(rules.timer));
    }

    function show(node, bar) {
        if (shown) shown.bar.hidden = true;
        shown = { node, bar };
        bar.hidden = false;
        document.dispatchEvent(new CustomEvent('upfluent-ab:show', { detail: bar }));
    }

    function ask(ids) {
        fetch(config.url + '?action=upfluent_ab_bars&ids=' + ids.join(','), { credentials: 'same-origin', cache: 'no-store' })
            .then((response) => {
                if (!response.ok) throw new Error(String(response.status));
                return response.json();
            })
            .then((html) => {
                ids.forEach((id) => { answers[id] = html[id] || ''; });
                write('sessionStorage', 'answers', JSON.stringify({ seal: config.seal, until: Date.now() + ANSWERS_KEEP_MS, html: answers }));
            })
            // No answer: go on with the announcements that are in the page, and ask again on the next one.
            .catch(() => ids.forEach((id) => { answers[id] = ''; }))
            .then(choose);
    }

    function choose() {
        for (const node of nodes) {
            if (empty.includes(node) || !fits(node)) continue;
            if (node.tagName !== 'TEMPLATE') {
                show(node, node);
                return;
            }
            const html = answers[node.getAttribute('data-id')];
            if (html === undefined) {
                ask(nodes.filter((other) => other.tagName === 'TEMPLATE' && fits(other)).map((other) => other.getAttribute('data-id')));
                return;
            }
            if (html) {
                node.insertAdjacentHTML('afterend', html);
                show(node, node.nextElementSibling);
                return;
            }
        }
    }

    // Only free shipping progress, and no free shipping for this cart (bar.js): the next one's turn.
    document.addEventListener('upfluent-ab:empty', (event) => {
        if (!shown || shown.bar !== event.detail) return;
        empty.push(shown.node);
        choose();
    });

    choose();
})();
