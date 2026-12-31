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
        if (data.messages.length) {
            this.after = Math.max(this.after, data.messages[data.messages.length - 1].id);
            window.dispatchEvent(new CustomEvent('live-messages', { detail: data.messages }));
        }
    },
    toast(item) {
        this.toasts.push(item);
        setTimeout(() => (this.toasts = this.toasts.filter((toast) => toast.id !== item.id)), 6000);
    },
    watch(channel, after) {
        this.channel = channel;
        this.after = after;
        this.resume();
    },
});

/**
 * Messenger: shows your message straight away and receives new ones from the live store.
 */
Alpine.data('messenger', (config) => ({
    messages: config.messages,
    body: '',
    sending: false,
    error: '',
    init() {
        this.$nextTick(() => this.scrollDown());
        window.addEventListener('live-messages', (event) => this.receive(event.detail));
        Alpine.store('live').watch(config.channel, config.lastId);
    },
    receive(incoming) {
        const nearBottom = this.isNearBottom();
        incoming.forEach((message) => {
            if (!this.messages.some((known) => known.id === message.id)) {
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
                body: JSON.stringify({ channel: config.channel, body }),
            });
            if (!response.ok) {
                throw new Error();
            }
            const { message } = await response.json();
            const live = Alpine.store('live');
            live.after = Math.max(live.after, message.id);
            this.messages = this.messages.filter((known) => known.id !== tempId && known.id !== message.id).concat(message);
        } catch (error) {
            this.messages = this.messages.filter((known) => known.id !== tempId);
            this.body = body;
            this.error = 'Your message could not be sent. Check your connection and try again.';
        } finally {
            this.sending = false;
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
