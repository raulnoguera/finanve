import Alpine from 'alpinejs';
import { Chart, DoughnutController, ArcElement, BarController, BarElement, CategoryScale, LinearScale, Tooltip, Legend } from 'chart.js';

Chart.register(DoughnutController, ArcElement, BarController, BarElement, CategoryScale, LinearScale, Tooltip, Legend);
window.Chart = Chart;
window.Alpine = Alpine;

// Tema: respeta preferencia guardada o la del sistema
const stored = localStorage.getItem('theme');
if (stored === 'dark' || (!stored && matchMedia('(prefers-color-scheme: dark)').matches)) {
    document.documentElement.classList.add('dark');
}

Alpine.data('theme', () => ({
    dark: document.documentElement.classList.contains('dark'),
    toggle() {
        this.dark = !this.dark;
        document.documentElement.classList.toggle('dark', this.dark);
        try { localStorage.setItem('theme', this.dark ? 'dark' : 'light'); } catch (e) {}
    },
}));

// Formulario de movimiento con equivalencia en vivo USD <-> Bs
const moneyFormDef = (rate, defaults = {}) => ({
    rate,
    type: 'expense',
    newCat: false,
    currency: 'USD',
    amount: '',
    ...defaults,
    get hint() {
        const n = parseFloat(this.amount);
        if (!n || !this.rate) return '';
        return this.currency === 'USD'
            ? '≈ Bs ' + (n * this.rate).toLocaleString('es-VE', { maximumFractionDigits: 2 })
            : '≈ $' + (n / this.rate).toLocaleString('en-US', { maximumFractionDigits: 2 });
    },
});
Alpine.data('moneyForm', moneyFormDef);

// Deuda con detalles: copia las propiedades (incluidos getters) del formulario de montos y suma filas
Alpine.data('debtForm', (rate) => {
    const extra = {
        rows: [], total: '',
        get detailSum() { return this.rows.reduce((s, r) => s + (parseFloat(r.amount) || 0), 0); },
        addRow() { this.rows.push({ name: '', amount: '' }); },
        removeRow(i) { this.rows.splice(i, 1); },
    };
    return Object.defineProperties({}, { ...Object.getOwnPropertyDescriptors(moneyFormDef(rate)), ...Object.getOwnPropertyDescriptors(extra) });
});

// Calculadora del mercado: lista de productos con total en vivo, guardada en el dispositivo.
Alpine.data('market', (cfg) => ({
    key: 'finanve.market.' + cfg.user,
    items: [],
    budget: '',
    budgetCur: cfg.base,
    budgetAsked: false,         // ya se preguntó el presupuesto de esta compra
    editBudget: false,
    alert: null,
    alertTimer: null,
    flow: null,                // null = aún no elige | 'detail' | 'total'
    place: '',
    mode: cfg.base,            // moneda en que se escriben los precios (USD o VES en Venezuela)
    form: { name: '', price: '', qty: 1 },
    sheet: false,
    final: '',
    error: '',
    names: [],

    init() {
        try {
            if (cfg.saved) localStorage.removeItem(this.key);
            const s = JSON.parse(localStorage.getItem(this.key) || 'null');
            if (s) { this.items = s.items || []; this.budget = s.budget || ''; this.names = s.names || []; this.place = s.place || ''; this.flow = s.flow || null; this.budgetCur = s.budgetCur || cfg.base; this.budgetAsked = !!(s.budgetAsked || this.budget || this.items.length); }
            if (this.items.length && !this.flow) this.flow = 'detail';
        } catch (e) {}
        const save = () => { try { localStorage.setItem(this.key, JSON.stringify({ items: this.items, budget: this.budget, budgetCur: this.budgetCur, budgetAsked: this.budgetAsked, names: this.names.slice(0, 60), place: this.place, flow: this.flow })); } catch (e) {} };
        this.$watch('items', save, { deep: true });
        this.$watch('budget', save);
        this.$watch('budgetCur', save);
        this.$watch('budgetAsked', save);
        // Avisa solo al subir de nivel: al acercarse, al llegar y al pasarse
        this.$watch('level', (now, before) => { if (this.rank(now) > this.rank(before) && this.rank(now) > 1 && !this.editBudget && this.budgetAsked) this.warn(now); else if (this.rank(now) < 2) this.alert = null; });
        this.$watch('place', save);
        this.$watch('flow', save);
    },

    round(n) { return Math.round(n * 100) / 100; },
    num(n) {
        const f = cfg.fmt;
        const [i, d] = Math.abs(n).toFixed(f.decimals).split('.');
        return i.replace(/\B(?=(\d{3})+(?!\d))/g, f.thou) + (d ? f.dec + d : '');
    },
    fmt(n) {
        const f = cfg.fmt, t = this.num(n);
        return (n < 0 ? '−' : '') + (f.after ? t + ' ' + f.symbol : f.symbol + t);
    },
    ves(n) {
        if (!cfg.rate) return '';
        return 'Bs ' + (n * cfg.rate).toLocaleString('es-VE', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    },
    unit(i) { return i.cur === 'VES' ? 'Bs ' + i.price.toLocaleString('es-VE', { maximumFractionDigits: 2 }) : this.fmt(i.price); },

    get total() { return this.round(this.items.reduce((s, i) => s + i.qty * i.base, 0)); },
    get count() { return this.items.reduce((s, i) => s + i.qty, 0); },
    // Presupuesto de la compra, siempre en la moneda base
    get limit() {
        const b = parseFloat(String(this.budget).replace(',', '.'));
        if (!(b > 0) || (this.budgetCur === 'VES' && !cfg.rate)) return null;
        return this.round(this.budgetCur === 'VES' ? b / cfg.rate : b);
    },
    get left() { return this.limit === null ? null : this.round(this.limit - this.total); },
    get pct() { return this.limit ? Math.min(100, this.total / this.limit * 100) : 0; },
    get level() { return this.levelFor(this.total); },
    levelFor(total) {
        if (this.limit === null) return null;
        const left = this.round(this.limit - total);
        return left < 0 ? 'over' : left === 0 ? 'full' : total >= this.limit * 0.8 ? 'near' : 'ok';
    },
    rank(l) { return { ok: 1, near: 2, full: 3, over: 4 }[l] || 0; },
    get status() {
        if (this.left === null) return '';
        if (this.level === 'over') return 'Te pasaste por ' + this.fmt(-this.left);
        if (this.level === 'full') return 'Llegaste justo a tu presupuesto';
        return (this.level === 'near' ? 'Ya casi: te quedan ' : 'Te quedan ') + this.fmt(this.left);
    },
    // Aviso antes de agregar el producto que se está escribiendo
    get upcoming() {
        const price = parseFloat(String(this.form.price).replace(',', '.'));
        if (this.limit === null || !(price > 0) || (this.mode === 'VES' && !cfg.rate)) return null;
        const base = this.round(this.mode === 'VES' ? price / cfg.rate : price);
        const total = this.round(this.total + base * Math.max(1, parseInt(this.form.qty) || 1));
        const level = this.levelFor(total);
        if (level === 'over') return { level, text: 'Si lo agregas te pasas por ' + this.fmt(this.round(total - this.limit)) };
        if (level === 'near' || level === 'full') return { level, text: 'Si lo agregas llegas al ' + Math.round(total / this.limit * 100) + ' % de tu presupuesto' };
        return null;
    },
    warn(level) {
        this.alert = { level, title: { near: 'Te estás acercando a tu presupuesto', full: 'Llegaste a tu presupuesto', over: '¡Te pasaste del presupuesto!' }[level] };
        try { navigator.vibrate && navigator.vibrate(level === 'over' ? [180, 80, 180] : 120); } catch (e) {}
        clearTimeout(this.alertTimer);
        if (level !== 'over') this.alertTimer = setTimeout(() => { this.alert = null; }, 6000);
    },
    start(withBudget) {
        if (!withBudget) this.budget = '';
        this.budgetAsked = true;
        this.editBudget = false;
        // Si la lista ya está cerca o pasada del monto nuevo, se avisa de una vez
        if (this.rank(this.level) > 1 && this.items.length) this.warn(this.level);
        else this.alert = null;
    },
    askBudget() { this.editBudget = true; this.alert = null; this.$nextTick(() => this.$refs.budget && this.$refs.budget.focus()); },

    add() {
        const price = parseFloat(String(this.form.price).replace(',', '.'));
        if (!price || price <= 0) { this.error = 'Escribe el precio del producto.'; this.$refs.price.focus(); return; }
        this.error = '';
        const name = this.form.name.trim();
        const base = this.mode === 'VES' ? price / cfg.rate : price;
        this.items.unshift({ id: Date.now() + Math.random(), name, qty: Math.max(1, parseInt(this.form.qty) || 1), price, cur: this.mode, base: this.round(base) });
        if (name && !this.names.includes(name)) this.names.unshift(name);
        this.form.name = ''; this.form.price = ''; this.form.qty = 1;
        this.$refs.name.focus();
    },
    step(i, d) { i.qty = Math.max(1, i.qty + d); },
    remove(i) { this.items = this.items.filter(x => x.id !== i.id); },
    clear() { if (this.items.length && confirm('¿Vaciar la lista?')) { this.items = []; this.budget = ''; this.budgetAsked = false; this.alert = null; } },
    openSave() { this.final = this.total.toFixed(2); this.sheet = true; },
    payload() { return JSON.stringify(this.items.map(i => ({ name: i.name, qty: i.qty, price: i.base }))); },
}));

// Foto de la factura: la reduce en el teléfono (sube rápido con poca señal) antes de enviarla
Alpine.data('receiptPicker', () => ({
    preview: null,
    busy: false,
    async pick(e) {
        const file = e.target.files[0];
        e.target.value = '';
        if (!file) return;
        this.busy = true;
        let out = file;
        try {
            const url = URL.createObjectURL(file);
            const img = new Image();
            img.src = url;
            await img.decode();
            const k = Math.min(1, 1600 / Math.max(img.naturalWidth, img.naturalHeight));
            const c = document.createElement('canvas');
            c.width = Math.round(img.naturalWidth * k);
            c.height = Math.round(img.naturalHeight * k);
            c.getContext('2d').drawImage(img, 0, 0, c.width, c.height);
            URL.revokeObjectURL(url);
            const blob = await new Promise(ok => c.toBlob(ok, 'image/jpeg', 0.8));
            if (blob) out = new File([blob], 'factura.jpg', { type: 'image/jpeg' });
        } catch (err) {} // si el navegador no puede procesarla, se envía tal cual
        const dt = new DataTransfer();
        dt.items.add(out);
        this.$refs.file.files = dt.files;
        if (this.preview) URL.revokeObjectURL(this.preview);
        this.preview = URL.createObjectURL(out);
        this.busy = false;
    },
    drop() {
        this.$refs.file.value = '';
        URL.revokeObjectURL(this.preview);
        this.preview = null;
    },
}));

// Inclinación 3D de una tarjeta según el puntero
Alpine.data('tilt', () => ({
    ok: matchMedia('(hover: hover) and (pointer: fine)').matches && !matchMedia('(prefers-reduced-motion: reduce)').matches,
    move(e) {
        if (!this.ok) return;
        const r = this.$refs.card.getBoundingClientRect();
        const x = (e.clientX - r.left) / r.width - .5, y = (e.clientY - r.top) / r.height - .5;
        this.$refs.card.style.setProperty('--ry', (x * 9).toFixed(2) + 'deg');
        this.$refs.card.style.setProperty('--rx', (-y * 7).toFixed(2) + 'deg');
    },
    reset() { this.$refs.card.style.setProperty('--rx', '0deg'); this.$refs.card.style.setProperty('--ry', '0deg'); },
}));

// Formato de montos en la moneda base (usa la configuración que inyecta el layout)
window.finMoney = (n) => {
    const f = (window.FIN && window.FIN.fmt) || { symbol: '$', decimals: 2, dec: '.', thou: ',', after: false };
    const [i, d] = Math.abs(n).toFixed(f.decimals).split('.');
    const t = i.replace(/\B(?=(\d{3})+(?!\d))/g, f.thou) + (d ? f.dec + d : '');
    return (n < 0 ? '−' : '') + (f.after ? t + ' ' + f.symbol : f.symbol + t);
};

// Compartir un gasto: % por persona, parte que queda a cargo de quien lo registró y total en vivo
Alpine.data('share', (cfg) => ({
    amount: cfg.amount,
    rows: cfg.rows,    // [{ id, name, on, percent }]
    get total() { return this.rows.filter(r => r.on).reduce((s, r) => s + (parseFloat(r.percent) || 0), 0); },
    get mine() { return Math.round((100 - this.total) * 100) / 100; },
    get invalid() { return this.total > 100.0001 || this.rows.some(r => r.on && !(parseFloat(r.percent) > 0)); },
    money(pct) { return window.finMoney(this.amount * (parseFloat(pct) || 0) / 100); },
    toggle(r) { if (r.on && !(parseFloat(r.percent) > 0)) r.percent = Math.max(1, Math.min(50, this.mine)); },
    equal() {
        const on = this.rows.filter(r => r.on);
        if (!on.length) return;
        const each = Math.floor(10000 / (on.length + 1)) / 100;   // incluye tu parte
        on.forEach(r => r.percent = each);
    },
}));

// Carrusel: desliza (scroll-snap), puntos, flechas y avance automático con pausa
Alpine.data('slides', (n) => ({
    n, i: 0, playing: false, paused: false, timer: null,
    reduce: matchMedia('(prefers-reduced-motion: reduce)').matches,
    init() {
        this.playing = !this.reduce && n > 1;
        const t = this.$refs.track;
        t.addEventListener('scroll', () => {
            const w = t.clientWidth || 1;
            this.i = Math.max(0, Math.min(n - 1, Math.round(t.scrollLeft / w)));
        }, { passive: true });
        this.start();
    },
    go(k) {
        this.i = (k + n) % n;
        const t = this.$refs.track;
        t.scrollTo({ left: this.i * t.clientWidth, behavior: this.reduce ? 'auto' : 'smooth' });
    },
    next() { this.go(this.i + 1); },
    prev() { this.go(this.i - 1); },
    start() {
        clearInterval(this.timer);
        if (this.playing && n > 1) this.timer = setInterval(() => { if (!this.paused) this.next(); }, 7000);
    },
    toggle() { this.playing = !this.playing; this.start(); },
}));

// Gráfica de dona / barras
window.finChart = (el, cfg) => new Chart(el, cfg);

Alpine.start();
