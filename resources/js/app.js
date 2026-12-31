import Alpine from 'alpinejs';
import Chart from 'chart.js/auto';

window.Chart = Chart;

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

Alpine.data('liveClock', () => ({
    now: new Date(),
    init() {
        setInterval(() => (this.now = new Date()), 1000);
    },
    get time() {
        return this.now.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
    },
    get date() {
        return this.now.toLocaleDateString([], { weekday: 'long', month: 'short', day: 'numeric' });
    },
}));

/**
 * Messenger: polls the server for new messages in the open channel.
 */
Alpine.data('messenger', (config) => ({
    messages: config.messages,
    lastId: config.lastId,
    body: '',
    sending: false,
    init() {
        this.$nextTick(() => this.scrollDown());
        setInterval(() => this.poll(), 5000);
    },
    scrollDown() {
        const list = this.$refs.list;
        if (list) {
            list.scrollTop = list.scrollHeight;
        }
    },
    async poll() {
        const response = await fetch(`${config.pollUrl}&after=${this.lastId}`, { headers: { Accept: 'application/json' } });
        if (!response.ok) {
            return;
        }
        const data = await response.json();
        if (data.messages.length) {
            this.messages.push(...data.messages);
            this.lastId = data.messages[data.messages.length - 1].id;
            this.$nextTick(() => this.scrollDown());
        }
    },
    async send() {
        if (!this.body.trim() || this.sending) {
            return;
        }
        this.sending = true;
        const response = await fetch(config.sendUrl, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
            },
            body: JSON.stringify({ channel: config.channel, body: this.body }),
        });
        this.sending = false;
        if (response.ok) {
            this.body = '';
            await this.poll();
        }
    },
}));

/**
 * Renders a Chart.js chart from a JSON config placed on the canvas element.
 */
Alpine.data('chart', (config) => ({
    init() {
        new Chart(this.$refs.canvas, config);
    },
}));

window.Alpine = Alpine;
Alpine.start();
