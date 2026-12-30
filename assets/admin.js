/**
 * UpFluent Announcement Bar: settings screen.
 *
 * Plain JavaScript, no build step. Mounts into #upfluent-ab-app (AdminMenu::render)
 * and reads its config from window.upfluentAbAdmin (wp_localize_script in the main file).
 * Strings go through wp.i18n so they are translatable.
 *
 * Two views: the list of announcements, where every change is saved at once, and
 * the editor of one announcement with a Save button. The preview is the bar the
 * server prints for the unsaved values (Rest::preview), run by the real bar.js.
 */
(function () {
    'use strict';

    const cfg = window.upfluentAbAdmin || {};
    const { __, sprintf } = window.wp && window.wp.i18n ? window.wp.i18n : { __: (s) => s, sprintf: (s) => s };
    const PREVIEW_WAIT_MS = 300;
    const root = document.getElementById('upfluent-ab-app');
    if (!root) return;

    const esc = (s) => String(s == null ? '' : s).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const copyOf = (value) => JSON.parse(JSON.stringify(value));

    // Listed only when the site has a store (FluentCart or WooCommerce); their saved values are kept either way.
    const STORE_PAGE_TYPES = ['shop', 'product', 'cart', 'checkout'];
    const PAGE_TYPES = [
        ['home', __('Home page', 'upfluent-announcement-bar')],
        ['shop', __('Shop and product categories', 'upfluent-announcement-bar')],
        ['product', __('Product pages', 'upfluent-announcement-bar')],
        ['cart', __('Cart page', 'upfluent-announcement-bar')],
        ['checkout', __('Checkout page', 'upfluent-announcement-bar')],
        ['post', __('Blog and posts', 'upfluent-announcement-bar')],
        ['other', __('All other pages', 'upfluent-announcement-bar')],
    ].filter(([key]) => cfg.hasStore || !STORE_PAGE_TYPES.includes(key));

    // Fields that show or hide others: the editor is drawn again when they change.
    const REDRAW_FIELDS = ['countdown.type', 'shipping.enabled', 'place', 'who.crm'];

    let bars = null;
    let draft = null; // the announcement being edited
    let dirty = false;
    let busy = false;
    let notice = null; // { type: 'ok'|'err', text }
    let welcome = new URLSearchParams(window.location.search).get('welcome') === '1';
    let previewTimer = 0;
    let previewLatest = 0;

    function api(route, body) {
        return fetch(cfg.restUrl + route, {
            method: body === undefined ? 'GET' : 'POST',
            credentials: 'same-origin',
            headers: { 'X-WP-Nonce': cfg.nonce, 'Content-Type': 'application/json' },
            body: body === undefined ? undefined : JSON.stringify(body),
        }).then((r) => r.json().then((data) => {
            if (!r.ok) throw new Error((data && data.message) || __('Something went wrong. Please try again.', 'upfluent-announcement-bar'));
            return data;
        }));
    }

    /* ── Pieces ── */

    const get = (path) => path.split('.').reduce((target, key) => target[key], draft);

    function setField(path, value) {
        const keys = path.split('.');
        const last = keys.pop();
        keys.reduce((target, key) => target[key], draft)[last] = value;
    }

    function toggle(name, label, help) {
        return `<label class="upf-toggle"><input type="checkbox" data-field="${name}" ${get(name) ? 'checked' : ''}>
            <span><strong>${esc(label)}</strong>${help ? `<small>${esc(help)}</small>` : ''}</span></label>`;
    }

    function check(name, label) {
        return `<label class="upf-check"><input type="checkbox" data-field="${name}" ${get(name) ? 'checked' : ''}> ${esc(label)}</label>`;
    }

    function input(name, label, attributes) {
        const extra = Object.entries(Object.assign({ type: 'text' }, attributes)).map(([key, value]) => `${key}="${esc(value)}"`).join(' ');
        return `<label class="upf-field"><span>${esc(label)}</span><input ${extra} data-field="${name}" value="${esc(get(name))}"></label>`;
    }

    function select(name, label, options) {
        return `<label class="upf-field"><span>${esc(label)}</span><select data-field="${name}">${options.map(([key, text]) =>
            `<option value="${key}" ${key === get(name) ? 'selected' : ''}>${esc(text)}</option>`).join('')}</select></label>`;
    }

    function color(name, label) {
        return `<label class="upf-color"><input type="color" data-field="${name}" value="${esc(get(name))}"> ${esc(label)}</label>`;
    }

    function addresses(name, label) {
        return `<label class="upf-field"><span>${esc(label)}</span>
            <textarea rows="3" data-field="${name}" data-lines placeholder="/sale/">${esc(get(name).join('\n'))}</textarea></label>`;
    }

    const help = (text) => `<p class="upf-help">${esc(text)}</p>`;

    function card(title, body) {
        return `<section class="upf-card"><div class="upf-card-head"><h2 class="upf-card-title">${esc(title)}</h2></div>
            <div class="upf-card-body upf-stack">${body}</div></section>`;
    }

    function welcomePanel() {
        if (!welcome) return '';
        return `<section class="upf-card upf-welcome">
            <div class="upf-card-head">
                <h2 class="upf-card-title">${esc(__('Welcome to UpFluent Announcement Bar', 'upfluent-announcement-bar'))}</h2>
                <button type="button" class="button" data-do="welcome">${esc(__('Dismiss', 'upfluent-announcement-bar'))}</button>
            </div>
            <div class="upf-card-body"><ol class="upf-steps">
                <li>${esc(__('Add an announcement and type your message. More than one message scrolls across the bar.', 'upfluent-announcement-bar'))}</li>
                <li>${esc(__('Pick your colours, and choose when it shows and who sees it.', 'upfluent-announcement-bar'))}</li>
                <li>${esc(__('Switch it on and save. It shows at the top of your site.', 'upfluent-announcement-bar'))}</li>
            </ol></div>
        </section>`;
    }

    /* ── What an announcement says about itself in the list ── */

    /** "2026-11-27T09:00" as the visitor's language writes it. The time is the site's, whatever the browser's timezone. */
    function when(local) {
        return new Date(local + ':00Z').toLocaleString(undefined, { timeZone: 'UTC', dateStyle: 'medium', timeStyle: 'short' });
    }

    function status(bar) {
        const ends = [bar.end, bar.countdown.type === 'date' && !bar.countdown.done ? bar.countdown.at : ''].filter(Boolean).sort()[0] || '';
        if (!bar.enabled) return ['off', __('Off', 'upfluent-announcement-bar')];
        if (ends && ends <= cfg.now) return ['off', __('Ended', 'upfluent-announcement-bar')];
        if (bar.start && bar.start > cfg.now) return ['soon', __('Scheduled', 'upfluent-announcement-bar')];
        return ['on', __('On', 'upfluent-announcement-bar')];
    }

    function schedule(bar) {
        const parts = [];
        /* translators: %s: a date and time */
        if (bar.start) parts.push(sprintf(__('From %s', 'upfluent-announcement-bar'), when(bar.start)));
        /* translators: %s: a date and time */
        if (bar.end) parts.push(sprintf(__('until %s', 'upfluent-announcement-bar'), when(bar.end)));
        return parts.join(' ') || __('Always', 'upfluent-announcement-bar');
    }

    function audience(bar) {
        const who = bar.who;
        const parts = [
            { in: __('logged in', 'upfluent-announcement-bar'), out: __('logged out', 'upfluent-announcement-bar') }[who.login],
            { new: __('new visitors', 'upfluent-announcement-bar'), returning: __('returning visitors', 'upfluent-announcement-bar') }[who.visit],
            { phone: __('on a phone', 'upfluent-announcement-bar'), desktop: __('on a computer or tablet', 'upfluent-announcement-bar') }[who.device],
            /* translators: %s: the name of a campaign */
            who.campaign ? sprintf(__('from campaign “%s”', 'upfluent-announcement-bar'), who.campaign) : '',
            who.crm === 'any' ? '' : (cfg.hasCrm ? { has: __('with some FluentCRM tags or lists', 'upfluent-announcement-bar'), not: __('without some FluentCRM tags or lists', 'upfluent-announcement-bar') }[who.crm] : __('nobody: FluentCRM is not active', 'upfluent-announcement-bar')),
        ].filter(Boolean);
        return parts.join(', ') || __('Everyone', 'upfluent-announcement-bar');
    }

    /** The announcement above this one that every visitor gets on every page, so this one never shows. */
    function blocker(index) {
        return bars.slice(0, index).find((bar) => status(bar)[0] === 'on' && !bar.end && !bar.dismiss
            && (bar.countdown.type === 'none' || bar.countdown.done)
            && (bar.messages.length || bar.coupon.code || bar.button.text || bar.countdown.type !== 'none' || !bar.shipping.enabled)
            && audience(bar) === __('Everyone', 'upfluent-announcement-bar')
            && bar.place === 'types' && PAGE_TYPES.every(([key]) => bar.show[key]) && !bar.except.length);
    }

    function title(bar) {
        return bar.name || (bar.messages[0] && bar.messages[0].text) || __('Untitled announcement', 'upfluent-announcement-bar');
    }

    /* ── List ── */

    function listRow(bar, index) {
        const [state, label] = status(bar);
        const above = state === 'on' || state === 'soon' ? blocker(index) : null;
        const action = (name, text, isOff) => `<button type="button" class="button" data-do="${name}" data-index="${index}" ${isOff || busy ? 'disabled' : ''}>${esc(text)}</button>`;
        /* translators: %s: the name of an announcement */
        const switchLabel = sprintf(__('Show “%s” on the site', 'upfluent-announcement-bar'), title(bar));
        return `<li class="upf-row">
            <input type="checkbox" class="upf-switch" data-do="enable" data-index="${index}" ${bar.enabled ? 'checked' : ''} ${busy ? 'disabled' : ''} aria-label="${esc(switchLabel)}">
            <div class="upf-row-main">
                <button type="button" class="upf-row-title" data-do="edit" data-index="${index}">${esc(title(bar))}</button>
                <span class="upf-state upf-state-${state}">${esc(label)}</span>
                <p class="upf-help"><span class="upf-swatch" style="background:${esc(bar.look.background)}"></span>${esc(schedule(bar))} &middot; ${esc(audience(bar))}</p>
                ${above ? `<p class="upf-help upf-warn">${esc(sprintf(/* translators: %s: the name of another announcement */ __('Never shows: “%s” above it is for everyone. Move this one up.', 'upfluent-announcement-bar'), title(above)))}</p>` : ''}
            </div>
            <div class="upf-row-actions">
                <button type="button" class="button" data-do="up" data-index="${index}" ${index === 0 || busy ? 'disabled' : ''} aria-label="${esc(__('Move up', 'upfluent-announcement-bar'))}">&uarr;</button>
                <button type="button" class="button" data-do="down" data-index="${index}" ${index === bars.length - 1 || busy ? 'disabled' : ''} aria-label="${esc(__('Move down', 'upfluent-announcement-bar'))}">&darr;</button>
                ${action('edit', __('Edit', 'upfluent-announcement-bar'))}
                ${action('duplicate', __('Duplicate', 'upfluent-announcement-bar'), bars.length >= cfg.maxBars)}
                <button type="button" class="upf-link-danger" data-do="delete" data-index="${index}" ${busy ? 'disabled' : ''}>${esc(__('Delete', 'upfluent-announcement-bar'))}</button>
            </div>
        </li>`;
    }

    function listView() {
        const isFull = bars.length >= cfg.maxBars;
        return `
            <header class="upf-header upf-header-row">
                <div><h1>${esc(__('Announcement Bar', 'upfluent-announcement-bar'))}</h1>
                <p class="upf-subtitle">${esc(__('One announcement shows at a time: the first in this list that is on, on schedule and meant for the visitor.', 'upfluent-announcement-bar'))}</p></div>
                <button type="button" class="button button-primary" data-do="add" ${isFull || busy ? 'disabled' : ''}>${esc(__('Add an announcement', 'upfluent-announcement-bar'))}</button>
            </header>
            ${welcomePanel()}
            <div data-notice></div>
            <section class="upf-card">${bars.length
                ? `<ol class="upf-list">${bars.map(listRow).join('')}</ol>`
                : `<div class="upf-card-body"><p class="upf-empty">${esc(__('No announcements yet. Add one to get started.', 'upfluent-announcement-bar'))}</p></div>`}</section>
            ${isFull ? help(sprintf(/* translators: %d: the most announcements the list holds */ __('The list holds up to %d announcements.', 'upfluent-announcement-bar'), cfg.maxBars)) : ''}
            ${help(__('Put announcements for some visitors above the one for everyone, or nobody will see them.', 'upfluent-announcement-bar'))}`;
    }

    /* ── Editor ── */

    function messageRow(message, index) {
        const last = draft.messages.length - 1;
        return `<div class="upf-rule">
            <div class="upf-rule-main">
                <label class="upf-field"><span>${esc(__('Message', 'upfluent-announcement-bar'))}</span>
                    <input type="text" maxlength="${cfg.maxText}" data-message="${index}" data-key="text" value="${esc(message.text)}"></label>
                <div class="upf-field">
                    <label for="upfluent-ab-url-${index}"><span>${esc(__('Link: where a click on this message goes (optional)', 'upfluent-announcement-bar'))}</span></label>
                    <input type="url" id="upfluent-ab-url-${index}" placeholder="${esc(__('Paste a page address, starting with https://', 'upfluent-announcement-bar'))}" data-message="${index}" data-key="url" value="${esc(message.url)}">
                    <label class="upf-check upf-check-sub"><input type="checkbox" data-message="${index}" data-key="new_tab" ${message.new_tab ? 'checked' : ''}> ${esc(__('Open the link in a new tab', 'upfluent-announcement-bar'))}</label>
                </div>
                <div class="upf-rule-actions">
                    <button type="button" class="button" data-do="message-up" data-index="${index}" ${index === 0 ? 'disabled' : ''} aria-label="${esc(__('Move up', 'upfluent-announcement-bar'))}">&uarr;</button>
                    <button type="button" class="button" data-do="message-down" data-index="${index}" ${index === last ? 'disabled' : ''} aria-label="${esc(__('Move down', 'upfluent-announcement-bar'))}">&darr;</button>
                    <button type="button" class="upf-link-danger" data-do="message-remove" data-index="${index}">${esc(__('Remove', 'upfluent-announcement-bar'))}</button>
                </div>
            </div>
        </div>`;
    }

    function messagesCard() {
        const isFull = draft.messages.length >= cfg.maxMessages;
        return card(__('Messages', 'upfluent-announcement-bar'), `
            ${help(__('One message sits still in the middle of the bar. Two or more scroll across the screen, one after the other.', 'upfluent-announcement-bar'))}
            <div>${draft.messages.map(messageRow).join('')}</div>
            <div><button type="button" class="button" data-do="message-add" ${isFull ? 'disabled' : ''}>${esc(__('Add a message', 'upfluent-announcement-bar'))}</button>
                ${isFull ? `<span class="upf-help upf-inline">${esc(sprintf(/* translators: %d: the most messages the bar holds */ __('The bar holds up to %d messages.', 'upfluent-announcement-bar'), cfg.maxMessages))}</span>` : ''}</div>`);
    }

    function buttonCard() {
        return card(__('Button and coupon', 'upfluent-announcement-bar'), `
            <div class="upf-grid3">
                ${input('button.text', __('Button text', 'upfluent-announcement-bar'), { maxlength: cfg.maxShort, placeholder: __('Shop now', 'upfluent-announcement-bar') })}
                ${input('button.url', __('Button link', 'upfluent-announcement-bar'), { type: 'url', placeholder: 'https://' })}
            </div>
            <div class="upf-colors">${color('button.background', __('Button colour', 'upfluent-announcement-bar'))}${color('button.color', __('Button text colour', 'upfluent-announcement-bar'))}
                ${check('button.new_tab', __('Open in a new tab', 'upfluent-announcement-bar'))}</div>
            <div class="upf-grid3">
                ${input('coupon.code', __('Coupon code', 'upfluent-announcement-bar'), { maxlength: cfg.maxShort, placeholder: 'SAVE10' })}
                ${input('coupon.label', __('Text before the code', 'upfluent-announcement-bar'), { maxlength: cfg.maxShort })}
            </div>
            ${help(__('Visitors copy the code with one click. Create the coupon in your store first: the bar only shows the code.', 'upfluent-announcement-bar'))}`);
    }

    function countdownCard() {
        const type = draft.countdown.type;
        const texts = `<div class="upf-grid3">
            ${input('countdown.label', __('Text before the time', 'upfluent-announcement-bar'), { maxlength: cfg.maxShort })}
            ${input('countdown.done', __('When the time is up, say (empty: the bar goes away)', 'upfluent-announcement-bar'), { maxlength: cfg.maxShort })}</div>`;
        return card(__('Countdown', 'upfluent-announcement-bar'), `
            ${select('countdown.type', __('Count down', 'upfluent-announcement-bar'), [
                ['none', __('No countdown', 'upfluent-announcement-bar')],
                ['date', __('To a date and time, the same for everyone', 'upfluent-announcement-bar')],
                ['visitor', __('A number of minutes for each visitor', 'upfluent-announcement-bar')],
            ])}
            ${type === 'date' ? `${input('countdown.at', __('Ends on', 'upfluent-announcement-bar'), { type: 'datetime-local' })}${timezone()}` : ''}
            ${type === 'visitor' ? `${input('countdown.minutes', __('Minutes', 'upfluent-announcement-bar'), { type: 'number', min: 1, max: cfg.maxMinutes })}
                ${help(__('Starts when a visitor first sees the bar, and does not start again for them. Use it only for an offer that really ends then.', 'upfluent-announcement-bar'))}` : ''}
            ${type === 'none' ? '' : texts}`);
    }

    function shippingCard() {
        if (!cfg.hasStore) return '';
        const amountHelp = cfg.knowsAmount
            ? (cfg.hasFsb
                ? __('Leave empty to use the amount from your store: your rules in UpFluent Free Shipping Bar, or the Free shipping method in WooCommerce.', 'upfluent-announcement-bar')
                : __('Leave empty to use the Free shipping method in WooCommerce.', 'upfluent-announcement-bar'))
            : __('Type the order amount your store gives free shipping from. The bar only shows it: the checkout has to give it too.', 'upfluent-announcement-bar');
        return card(__('Free shipping progress', 'upfluent-announcement-bar'), `
            ${toggle('shipping.enabled', __('Show how far the cart is from free shipping', 'upfluent-announcement-bar'), __('Adds a message that follows the visitor’s cart, and a line that fills up.', 'upfluent-announcement-bar'))}
            ${draft.shipping.enabled ? `
                ${input('shipping.amount', __('Free shipping from', 'upfluent-announcement-bar'), { inputmode: 'decimal', maxlength: 12, placeholder: cfg.knowsAmount ? __('From your store', 'upfluent-announcement-bar') : '50' })}
                ${help(amountHelp)}
                ${input('shipping.intro', __('Empty cart', 'upfluent-announcement-bar'), { maxlength: cfg.maxText })}
                ${input('shipping.short', __('Not there yet', 'upfluent-announcement-bar'), { maxlength: cfg.maxText })}
                ${input('shipping.done', __('Reached', 'upfluent-announcement-bar'), { maxlength: cfg.maxText })}
                ${help(__('{threshold} is the amount needed and {remaining} what is still missing.', 'upfluent-announcement-bar'))}` : ''}`);
    }

    /* translators: %s: a timezone, such as America/New_York */
    const timezone = () => help(sprintf(__('In your site’s timezone (%s).', 'upfluent-announcement-bar'), cfg.timezone));

    function scheduleCard() {
        return card(__('When it shows', 'upfluent-announcement-bar'), `
            <div class="upf-grid3">
                ${input('start', __('Start (empty: right away)', 'upfluent-announcement-bar'), { type: 'datetime-local' })}
                ${input('end', __('End (empty: until you switch it off)', 'upfluent-announcement-bar'), { type: 'datetime-local' })}
            </div>
            ${timezone()}`);
    }

    function whereCard() {
        return card(__('Where it shows', 'upfluent-announcement-bar'), `
            ${select('place', __('Show it on', 'upfluent-announcement-bar'), [['types', __('Kinds of pages', 'upfluent-announcement-bar')], ['only', __('Only the pages I list', 'upfluent-announcement-bar')]])}
            ${draft.place === 'only'
                ? addresses('pages', __('Page addresses, one per line', 'upfluent-announcement-bar'))
                : `<div class="upf-checks">${PAGE_TYPES.map(([key, label]) => check('show.' + key, label)).join('')}</div>`}
            ${addresses('except', __('Never on these addresses, one per line (optional)', 'upfluent-announcement-bar'))}
            ${help(__('Paste a full address or only the part after your domain. A * stands for anything: /sale/* is every page under /sale/.', 'upfluent-announcement-bar'))}`);
    }

    function crmFields() {
        if (!cfg.hasCrm && draft.who.crm === 'any') {
            return help(__('With FluentCRM active, you can also choose by its tags and lists.', 'upfluent-announcement-bar'));
        }
        const choices = (group, label) => `<fieldset class="upf-choices"><legend>${esc(label)}</legend><div>${cfg.crm[group].map((row) =>
            `<label class="upf-check"><input type="checkbox" data-crm="${group}" value="${row.id}" ${draft.who[group].includes(row.id) ? 'checked' : ''}> ${esc(row.title)}</label>`).join('')
            || esc(__('None yet.', 'upfluent-announcement-bar'))}</div></fieldset>`;
        return `
            ${select('who.crm', __('FluentCRM contacts', 'upfluent-announcement-bar'), [
                ['any', __('Everyone', 'upfluent-announcement-bar')],
                ['has', __('Only contacts with one of these tags or lists', 'upfluent-announcement-bar')],
                ['not', __('Everyone except contacts with one of these', 'upfluent-announcement-bar')],
            ])}
            ${draft.who.crm === 'any' ? '' : `
                ${cfg.hasCrm ? `<div class="upf-grid3">${choices('tags', __('Tags', 'upfluent-announcement-bar'))}${choices('lists', __('Lists', 'upfluent-announcement-bar'))}</div>` : `<div class="upf-notice upf-notice-err">${esc(__('FluentCRM is not active, so nobody sees this announcement.', 'upfluent-announcement-bar'))}</div>`}
                ${help(__('FluentCRM recognises visitors who are logged in, or who came from a link in one of your emails. Everyone else counts as having no tags or lists.', 'upfluent-announcement-bar'))}`}`;
    }

    function whoCard() {
        return card(__('Who sees it', 'upfluent-announcement-bar'), `
            <div class="upf-grid3">
                ${select('who.login', __('Logged in', 'upfluent-announcement-bar'), [['any', __('Everyone', 'upfluent-announcement-bar')], ['in', __('Only logged in', 'upfluent-announcement-bar')], ['out', __('Only logged out', 'upfluent-announcement-bar')]])}
                ${select('who.visit', __('Visits', 'upfluent-announcement-bar'), [['any', __('Everyone', 'upfluent-announcement-bar')], ['new', __('First visit', 'upfluent-announcement-bar')], ['returning', __('Been here before', 'upfluent-announcement-bar')]])}
                ${select('who.device', __('Screen', 'upfluent-announcement-bar'), [['any', __('Every screen', 'upfluent-announcement-bar')], ['phone', __('Phones', 'upfluent-announcement-bar')], ['desktop', __('Computers and tablets', 'upfluent-announcement-bar')]])}
            </div>
            ${help(__('“Been here before” counts from the day you first use a visits rule: earlier visits were not noted.', 'upfluent-announcement-bar'))}
            ${input('who.campaign', __('Came from a campaign link (optional)', 'upfluent-announcement-bar'), { maxlength: cfg.maxShort, placeholder: 'black-friday' })}
            ${help(__('A word from the link you shared: the value of its utm_campaign, utm_source or another utm_ part.', 'upfluent-announcement-bar'))}
            ${crmFields()}
            ${help(__('A visitor has to match everything you set here.', 'upfluent-announcement-bar'))}`);
    }

    /* translators: %d: scroll speed from 1 (slowest) to 10 (fastest) */
    const speedLabel = () => sprintf(__('%d of 10', 'upfluent-announcement-bar'), draft.speed);

    function lookCard() {
        return card(__('Look and movement', 'upfluent-announcement-bar'), `
            <div class="upf-colors">${color('look.background', __('Bar colour', 'upfluent-announcement-bar'))}${color('look.text', __('Text colour', 'upfluent-announcement-bar'))}</div>
            <div class="upf-grid3">
                ${select('look.size', __('Text size', 'upfluent-announcement-bar'), [['small', __('Small', 'upfluent-announcement-bar')], ['medium', __('Medium', 'upfluent-announcement-bar')], ['large', __('Large', 'upfluent-announcement-bar')]])}
                <label class="upf-field upf-speed"><span>${esc(__('Scroll speed', 'upfluent-announcement-bar'))} <strong data-speed-value>${esc(speedLabel())}</strong></span>
                    <span class="upf-range"><small>${esc(__('Slower', 'upfluent-announcement-bar'))}</small>
                    <input type="range" min="1" max="10" step="1" data-field="speed" value="${esc(draft.speed)}">
                    <small>${esc(__('Faster', 'upfluent-announcement-bar'))}</small></span></label>
            </div>
            ${toggle('look.uppercase', __('Capital letters', 'upfluent-announcement-bar'), __('Shows every message in capitals, whatever way you typed it.', 'upfluent-announcement-bar'))}
            ${toggle('always_scroll', __('Scroll a single message too', 'upfluent-announcement-bar'), __('Off: one message sits still. On: it moves across the bar like several would.', 'upfluent-announcement-bar'))}
            ${toggle('dismiss', __('Let visitors close the bar', 'upfluent-announcement-bar'), __('Adds a close button. It stays closed for that visitor until you change what the bar says; the next announcement in the list that fits takes its place.', 'upfluent-announcement-bar'))}`);
    }

    function editorView() {
        return `
            <header class="upf-header">
                <button type="button" class="upf-back" data-do="back">&larr; ${esc(__('All announcements', 'upfluent-announcement-bar'))}</button>
                <h1>${esc(draft.id ? __('Edit announcement', 'upfluent-announcement-bar') : __('New announcement', 'upfluent-announcement-bar'))}</h1>
            </header>
            <div data-notice></div>
            <section class="upf-card upf-preview-card"><div class="upf-card-head"><h2 class="upf-card-title">${esc(__('Preview', 'upfluent-announcement-bar'))}</h2></div>
                <div class="upf-preview" data-preview></div></section>
            ${card(__('Announcement', 'upfluent-announcement-bar'), `
                ${toggle('enabled', __('Show it on my site', 'upfluent-announcement-bar'), __('Off: it does not show. Everything you typed is kept.', 'upfluent-announcement-bar'))}
                ${input('name', __('Name, only for you (optional)', 'upfluent-announcement-bar'), { maxlength: cfg.maxShort })}`)}
            ${messagesCard()}
            ${buttonCard()}
            ${countdownCard()}
            ${shippingCard()}
            ${scheduleCard()}
            ${whereCard()}
            ${whoCard()}
            ${lookCard()}
            <div class="upf-savebar">
                <button type="button" class="button button-primary" data-do="save" ${busy ? 'disabled' : ''}>${esc(__('Save changes', 'upfluent-announcement-bar'))}</button>
                <span class="upf-help" data-dirty></span>
            </div>`;
    }

    function drawPreview() {
        const mine = ++previewLatest;
        api('preview', draft).then((data) => {
            const box = root.querySelector('[data-preview]');
            if (!box || mine !== previewLatest) return;
            box.innerHTML = data.html || `<p class="upf-empty">${esc(__('Your bar appears here once it has a message.', 'upfluent-announcement-bar'))}</p>`;
            const bar = box.querySelector('[data-upfluent-ab]');
            if (!bar) return;
            // A click in the preview must not leave the unsaved screen.
            bar.querySelectorAll('a').forEach((link) => { link.target = '_blank'; link.rel = 'noopener'; });
            window.upfluentAbBar.setUp(bar, true);
        }).catch((error) => {
            const box = root.querySelector('[data-preview]');
            if (box && mine === previewLatest) box.innerHTML = `<p class="upf-empty">${esc(error.message)}</p>`;
        });
    }

    /* ── Screen ── */

    function render() {
        if (!bars) {
            root.innerHTML = help(notice ? notice.text : __('Loading…', 'upfluent-announcement-bar'));
            return;
        }
        // Drawing again keeps the keyboard where it was.
        const focused = root.contains(document.activeElement) ? document.activeElement.dataset : {};
        const field = focused.field || '';
        const action = focused.do ? `[data-do="${focused.do}"]${focused.index === undefined ? '' : `[data-index="${focused.index}"]`}` : '';
        root.innerHTML = draft ? editorView() : listView();
        const again = root.querySelector(field ? `[data-field="${field}"]` : action || '[data-none]');
        if (again) again.focus({ preventScroll: true });
        showNotice();
        showDirty();
        if (draft) drawPreview();
    }

    function showNotice() {
        const box = root.querySelector('[data-notice]');
        if (box) box.innerHTML = notice ? `<div class="upf-notice upf-notice-${notice.type}" role="status">${esc(notice.text)}</div>` : '';
    }

    function showDirty() {
        const label = root.querySelector('[data-dirty]');
        if (label) label.textContent = dirty ? __('You have unsaved changes.', 'upfluent-announcement-bar') : (notice && notice.type === 'ok' ? notice.text : '');
    }

    function changed() {
        dirty = true;
        notice = null;
        showNotice();
        showDirty();
        window.clearTimeout(previewTimer);
        previewTimer = window.setTimeout(drawPreview, PREVIEW_WAIT_MS);
    }

    /** Stores the whole list. On an error the screen goes back to what is stored. */
    function save(next, then) {
        busy = true;
        render();
        return api('settings', { bars: next }).then((data) => {
            bars = data.bars;
            dirty = false;
            notice = { type: 'ok', text: __('Saved.', 'upfluent-announcement-bar') };
            if (then) then();
        }).catch((error) => {
            notice = { type: 'err', text: error.message };
        }).then(() => {
            busy = false;
            render();
        });
    }

    function open(bar) {
        draft = copyOf(bar);
        dirty = false;
        notice = null;
        render();
        window.scrollTo(0, 0);
    }

    function swap(list, from, by) {
        const next = list.slice();
        next.splice(from + by, 0, next.splice(from, 1)[0]);
        return next;
    }

    function redraw() {
        dirty = true;
        notice = null;
        render();
    }

    const ACTIONS = {
        welcome: () => {
            welcome = false;
            const url = new URL(window.location.href);
            url.searchParams.delete('welcome');
            window.history.replaceState({}, '', url);
            render();
        },
        add: () => {
            open(Object.assign(copyOf(cfg.defaults), { enabled: true, messages: [{ text: '', url: '', new_tab: false }] }));
            root.querySelector('[data-key="text"]').focus({ preventScroll: true });
        },
        edit: (index) => open(bars[index]),
        duplicate: (index) => {
            /* translators: %s: the name of the announcement that was copied */
            const name = sprintf(__('%s (copy)', 'upfluent-announcement-bar'), title(bars[index])).slice(0, cfg.maxShort);
            const twin = Object.assign(copyOf(bars[index]), { id: '', name, enabled: false });
            save([...bars.slice(0, index + 1), twin, ...bars.slice(index + 1)]);
        },
        delete: (index) => {
            /* translators: %s: the name of an announcement */
            if (window.confirm(sprintf(__('Delete “%s”? This cannot be undone.', 'upfluent-announcement-bar'), title(bars[index])))) {
                save(bars.filter((bar, i) => i !== index));
            }
        },
        up: (index) => save(swap(bars, index, -1)),
        down: (index) => save(swap(bars, index, 1)),
        back: () => {
            if (dirty && !window.confirm(__('Leave without saving your changes?', 'upfluent-announcement-bar'))) return;
            draft = null;
            dirty = false;
            notice = null;
            render();
            window.scrollTo(0, 0);
        },
        save: () => {
            const isNew = !draft.id;
            const at = isNew ? 0 : bars.findIndex((bar) => bar.id === draft.id);
            // A new one goes on top: below one that everyone gets, it would never show.
            const next = isNew ? [draft, ...bars] : bars.map((bar, i) => (i === at ? draft : bar));
            save(next, () => { draft = copyOf(bars[at]); });
        },
        'message-add': () => {
            draft.messages.push({ text: '', url: '', new_tab: false });
            redraw();
            const inputs = root.querySelectorAll('[data-key="text"]');
            inputs[inputs.length - 1].focus();
        },
        'message-remove': (index) => { draft.messages.splice(index, 1); redraw(); },
        'message-up': (index) => { draft.messages = swap(draft.messages, index, -1); redraw(); },
        'message-down': (index) => { draft.messages = swap(draft.messages, index, 1); redraw(); },
    };

    root.addEventListener('input', (event) => {
        const el = event.target;
        if (el.dataset.message !== undefined) {
            draft.messages[Number(el.dataset.message)][el.dataset.key] = el.type === 'checkbox' ? el.checked : el.value;
            changed();
        } else if (el.dataset.crm) {
            const chosen = root.querySelectorAll(`[data-crm="${el.dataset.crm}"]:checked`);
            draft.who[el.dataset.crm] = Array.from(chosen).map((box) => Number(box.value));
            changed();
        } else if (el.dataset.field) {
            const isNumber = el.type === 'range' || el.type === 'number';
            setField(el.dataset.field, el.type === 'checkbox' ? el.checked
                : el.dataset.lines !== undefined ? el.value.split('\n')
                : isNumber ? Number(el.value) : el.value);
            if (el.dataset.field === 'speed') root.querySelector('[data-speed-value]').textContent = speedLabel();
            if (REDRAW_FIELDS.includes(el.dataset.field)) redraw(); else changed();
        }
    });

    root.addEventListener('change', (event) => {
        const el = event.target;
        if (el.dataset.do !== 'enable') return;
        save(bars.map((bar, i) => (i === Number(el.dataset.index) ? Object.assign({}, bar, { enabled: el.checked }) : bar)));
    });

    root.addEventListener('click', (event) => {
        const el = event.target.closest('button[data-do]');
        if (el) ACTIONS[el.dataset.do](Number(el.dataset.index));
    });

    window.addEventListener('beforeunload', (event) => {
        if (dirty) event.preventDefault();
    });

    render();
    api('settings').then((data) => {
        bars = data.bars;
    }).catch((error) => {
        notice = { type: 'err', text: error.message };
    }).then(render);
})();
