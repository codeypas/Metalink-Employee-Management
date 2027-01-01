import Alpine from 'alpinejs';

const pad = (value) => String(value).padStart(2, '0');

/**
 * Live timer for the clock-in card. Times come from the server; the browser only counts forward.
 */
Alpine.data('workTimer', (config) => ({
    worked: config.worked,
    breakUsed: config.breakUsed,
    allowance: config.allowance,
    working: config.working,
    onBreak: config.onBreak,
    init() {
        setInterval(() => {
            if (this.onBreak) {
                this.breakUsed++;
            } else if (this.working) {
                this.worked++;
            }
        }, 1000);
    },
    format(seconds) {
        return `${pad(Math.floor(seconds / 3600))}:${pad(Math.floor((seconds % 3600) / 60))}:${pad(seconds % 60)}`;
    },
    get breakLeft() {
        return Math.max(0, this.allowance - this.breakUsed);
    },
    get breakPercent() {
        return Math.min(100, Math.round((this.breakUsed / this.allowance) * 100));
    },
    get overrun() {
        return Math.max(0, this.breakUsed - this.allowance);
    },
}));

/**
 * The Back button. Each tab remembers the pages visited, so Back always opens the previous page:
 * filters count as the same page, and a form that was saved (or a record that was deleted) is skipped.
 */
Alpine.data('backButton', (userId) => ({
    previous: null,
    key: `visited-pages-${userId}`,
    init() {
        this.remember(performance.getEntriesByType('navigation')[0]?.type === 'back_forward');
        window.addEventListener('pageshow', (event) => event.persisted && this.remember(true));
        window.addEventListener('submit', (event) => {
            if (!event.defaultPrevented && event.target.method === 'post') {
                sessionStorage.setItem('form-sent', '1');
            }
        });
    },
    pages() {
        return JSON.parse(sessionStorage.getItem(this.key) ?? '[]');
    },
    save(pages) {
        sessionStorage.setItem(this.key, JSON.stringify(pages.slice(-50)));
    },
    remember(usedBrowserButtons) {
        const pages = this.pages();
        const isThisPage = (page) => page.split('?')[0] === location.pathname;
        const formSent = sessionStorage.getItem('form-sent');
        sessionStorage.removeItem('form-sent');
        if (formSent) {
            pages.pop();
        }
        const known = pages.findLastIndex(isThisPage);
        if (known !== -1 && (formSent || usedBrowserButtons || known === pages.length - 1)) {
            pages.length = known;
        }
        this.previous = pages.at(-1) ?? null;
        this.save([...pages, location.pathname + location.search]);
    },
    leave(event) {
        if (!(event.metaKey || event.ctrlKey || event.shiftKey)) {
            this.save(this.pages().slice(0, -1));
        }
    },
}));

/**
 * The top bar clock, in the company's time zone so it always matches shifts and clock-in times.
 */
Alpine.data('liveClock', (timeZone) => ({
    now: new Date(),
    init() {
        setInterval(() => (this.now = new Date()), 1000);
    },
    get time() {
        return this.now.toLocaleTimeString('en-US', { hour: 'numeric', minute: '2-digit', timeZone });
    },
    get date() {
        return this.now.toLocaleDateString('en-US', { weekday: 'long', month: 'short', day: 'numeric', timeZone });
    },
}));

/**
 * Top bar search. Menu pages match instantly; everything else is fetched once typing pauses.
 * Open with "/" or Ctrl/Cmd + K, move with the arrow keys, Enter to open.
 */
Alpine.data('quickSearch', (config) => ({
    query: '',
    results: [],
    selected: 0,
    open: false,
    expanded: false,
    message: '',
    timer: null,
    request: null,
    search() {
        clearTimeout(this.timer);
        this.request?.abort();
        const term = this.query.trim();
        const pages = config.pages.filter((page) => page.title.toLowerCase().includes(term.toLowerCase())).slice(0, 5);
        this.results = term ? pages : [];
        this.selected = 0;
        this.open = true;
        this.message = term.length < 2 ? 'Keep typing to search…' : 'Searching…';
        if (term.length >= 2) {
            this.timer = setTimeout(() => this.fetchResults(term, pages), 200);
        }
    },
    async fetchResults(term, pages) {
        const request = (this.request = new AbortController());
        try {
            const response = await fetch(`${config.url}?${new URLSearchParams({ q: term })}`, { headers: { Accept: 'application/json' }, signal: request.signal });
            if (!response.ok) {
                throw new Error();
            }
            const { results } = await response.json();
            if (!request.signal.aborted) {
                this.results = [...pages, ...results];
                this.message = `Nothing found for "${term}".`;
            }
        } catch (error) {
            if (!request.signal.aborted) {
                this.message = 'Search is not available right now. Please try again.';
            }
        }
    },
    move(step) {
        if (this.results.length) {
            this.selected = (this.selected + step + this.results.length) % this.results.length;
        }
    },
    go() {
        if (this.results[this.selected]) {
            window.location.href = this.results[this.selected].url;
        }
    },
    show() {
        this.expanded = true;
        this.$nextTick(() => this.$refs.input.focus());
    },
    close() {
        this.open = false;
        this.expanded = false;
    },
    shortcut(event) {
        const typing = event.target.matches?.('input, textarea, select, [contenteditable]');
        if ((event.key === '/' && !typing) || (event.key.toLowerCase() === 'k' && (event.metaKey || event.ctrlKey))) {
            event.preventDefault();
            this.show();
        }
    },
}));

const csrfToken = () => document.querySelector('meta[name="csrf-token"]')?.content ?? '';

/**
 * Live updates for the whole app: one small request every few seconds while the tab is visible.
 * Feeds the notification bell, unread badges, toasts and the open chat.
 */
Alpine.store('live', {
    url: null,
    since: null,
    unreadNotifications: 0,
    unreadMessages: 0,
    fresh: [],
    toasts: [],
    channel: null,
    after: 0,
    timer: null,
    busy: false,
    interval: 2500,

    start(config) {
        this.url = config.url;
        this.since = config.since;
        this.unreadNotifications = config.unreadNotifications;
        this.unreadMessages = config.unreadMessages;
        document.addEventListener('visibilitychange', () => (document.hidden ? this.stop() : this.resume()));
        window.addEventListener('focus', () => this.resume());
        this.schedule();
    },
    schedule(delay = this.interval) {
        clearTimeout(this.timer);
        if (!document.hidden) {
            this.timer = setTimeout(() => this.tick(), delay);
        }
    },
    stop() {
        clearTimeout(this.timer);
    },
    resume() {
        this.schedule(0);
    },
    async tick() {
        if (this.busy || !this.url) {
            return this.schedule();
        }
        this.busy = true;
        try {
            const params = new URLSearchParams({ since: this.since });
            if (this.channel) {
                params.set('channel', this.channel);
                params.set('after', this.after);
            }
            const response = await fetch(`${this.url}?${params}`, { headers: { Accept: 'application/json' } });
            if (response.status === 401 || response.status === 419) {
                return; // signed out: stop polling
            }
            if (response.ok) {
                this.apply(await response.json());
            }
        } catch (error) {
            // Offline or server restarting: try again on the next tick.
        } finally {
            this.busy = false;
        }
        this.schedule();
    },
    apply(data) {
        this.since = data.now;
        this.unreadNotifications = data.unreadNotifications;
        this.unreadMessages = data.unreadMessages;
        data.notifications.forEach((item) => {
            if (!this.fresh.some((known) => known.id === item.id)) {
                this.fresh.unshift(item);
                this.toast(item);
            }
        });
        if (data.messages.length && data.messages[0].channel === this.channel) {
            this.after = Math.max(this.after, data.messages[data.messages.length - 1].id);
            window.dispatchEvent(new CustomEvent('live-messages', { detail: data.messages }));
        }
    },
    toast(item) {
        this.toasts.push(item);
        setTimeout(() => (this.toasts = this.toasts.filter((toast) => toast.id !== item.id)), 6000);
    },
    unwatch() {
        this.channel = null;
    },
    watch(channel, after) {
        this.channel = channel;
        this.after = after;
        this.resume();
    },
});

/**
 * One chat conversation: shows your message straight away and receives new ones from the live store.
 * Shared by the full Messages page and the small chat box.
 */
const messenger = (config) => ({
    channel: config.channel ?? null,
    messages: config.messages ?? [],
    loading: false,
    body: '',
    sending: false,
    error: '',
    init() {
        this.$nextTick(() => this.scrollDown());
        window.addEventListener('live-messages', (event) => this.receive(event.detail));
        if (this.channel) {
            Alpine.store('live').watch(this.channel, config.lastId);
        }
    },
    receive(incoming) {
        const nearBottom = this.isNearBottom();
        incoming.forEach((message) => {
            if (message.channel === this.channel && !this.messages.some((known) => known.id === message.id)) {
                this.messages.push(message);
            }
        });
        if (nearBottom) {
            this.$nextTick(() => this.scrollDown());
        }
    },
    isNearBottom() {
        const list = this.$refs.list;
        return !list || list.scrollHeight - list.scrollTop - list.clientHeight < 120;
    },
    scrollDown() {
        const list = this.$refs.list;
        if (list) {
            list.scrollTop = list.scrollHeight;
        }
    },
    async send() {
        const body = this.body.trim();
        if (!body || this.sending) {
            return;
        }
        const channel = this.channel;
        const tempId = `pending-${Date.now()}`;
        this.messages.push({ id: tempId, body, mine: true, sender: 'You', initials: config.me.initials, avatar: config.me.avatar, time: 'Sending…', pending: true });
        this.body = '';
        this.error = '';
        this.sending = true;
        this.$nextTick(() => this.scrollDown());
        try {
            const response = await fetch(config.sendUrl, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken() },
                body: JSON.stringify({ channel, body }),
            });
            if (!response.ok) {
                throw new Error();
            }
            const { message } = await response.json();
            if (this.channel !== channel) {
                return; // another conversation was opened while sending
            }
            const live = Alpine.store('live');
            live.after = Math.max(live.after, message.id);
            this.messages = this.messages.filter((known) => known.id !== tempId && known.id !== message.id).concat(message);
        } catch (error) {
            if (this.channel !== channel) {
                return;
            }
            this.messages = this.messages.filter((known) => known.id !== tempId);
            this.body = body;
            this.error = 'Your message could not be sent. Check your connection and try again.';
        } finally {
            this.sending = false;
        }
    },
});

Alpine.data('messenger', messenger);

/**
 * The small chat box at the bottom right. Nothing is loaded until it is opened, and messages
 * are only marked as read while their conversation is on screen.
 */
Alpine.data('chatPopup', (config) => ({
    ...messenger(config),
    pageUrl: config.url,
    isOpen: false,
    title: '',
    filter: '',
    conversations: [],
    listMessage: 'Loading…',
    toggle() {
        this.isOpen ? this.hide() : this.show();
    },
    show(channel = this.channel) {
        this.isOpen = true;
        channel ? this.openConversation(channel) : this.showList();
    },
    hide() {
        this.isOpen = false;
        Alpine.store('live').unwatch();
    },
    matches() {
        const term = this.filter.trim().toLowerCase();
        return this.conversations.filter((item) => item.title.toLowerCase().includes(term));
    },
    async load(params = {}) {
        const response = await fetch(`${config.url}?${new URLSearchParams(params)}`, { cache: 'no-store', headers: { Accept: 'application/json' } });
        if (!response.ok) {
            throw new Error();
        }
        return response.json();
    },
    async showList() {
        this.channel = null;
        Alpine.store('live').unwatch();
        try {
            this.conversations = (await this.load()).conversations;
            this.listMessage = 'No one found.';
        } catch (error) {
            this.listMessage = 'Messages could not be loaded. Please try again.';
        }
    },
    async openConversation(channel) {
        if (this.channel !== channel) {
            this.messages = [];
            this.body = '';
            this.title = this.conversations.find((item) => item.channel === channel)?.title ?? '';
        }
        this.channel = channel;
        this.error = '';
        this.loading = true;
        this.$nextTick(() => this.$refs.body.focus());
        try {
            const thread = await this.load({ channel });
            if (this.channel !== channel || !this.isOpen) {
                return;
            }
            this.title = thread.channelTitle;
            this.messages = thread.messages;
            Alpine.store('live').watch(channel, thread.lastId);
            this.$nextTick(() => this.scrollDown());
        } catch (error) {
            this.error = 'This conversation could not be loaded. Please try again.';
        } finally {
            this.loading = false;
        }
    },
}));

/**
 * Renders a Chart.js chart from a JSON config. The library is only downloaded on pages that have a chart.
 */
Alpine.data('chart', (config) => ({
    async init() {
        const { default: Chart } = await import('chart.js/auto');
        new Chart(this.$refs.canvas, config);
    },
}));

window.Alpine = Alpine;
Alpine.start();
