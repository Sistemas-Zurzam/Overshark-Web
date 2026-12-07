// Campañas (/c/{slug}): armador de la landing (5 prendas, color y talla), regalo y reloj de 5 minutos.
// El servidor manda: App\Support\CampaignRemate guarda cuándo vence el regalo; aquí solo se pinta y se envía.
const header = document.querySelector('[data-cp-header]');
const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]);
const sizeOrder = ['XS', 'S', 'M', 'L', 'XL', 'XXL'];
const bySize = (a, b) => (sizeOrder.indexOf(a.toUpperCase()) + 1 || 99) - (sizeOrder.indexOf(b.toUpperCase()) + 1 || 99);

// ── Reloj del regalo (chip de la cabecera) ─────────────────────────────────────────────────────────
let left = 0;
let locked = false;
let ticker = null;

const chip = document.querySelector('[data-gift-chip]');
const safe = document.querySelector('[data-cp-safe]');
const paint = () => {
    if (!chip) {
        return;
    }
    const mm = String(Math.floor(left / 60)).padStart(2, '0');
    const ss = String(left % 60).padStart(2, '0');
    chip.classList.toggle('is-locked', locked);
    chip.classList.toggle('is-warn', !locked && left <= 180 && left > 60);
    chip.classList.toggle('is-hot', !locked && left <= 60);
    chip.querySelector('[data-gift-text]').textContent = locked ? 'REGALO ASEGURADO' : left <= 60 ? `¡ÚLTIMO MINUTO! ${mm}:${ss}` : `REGALO ${mm}:${ss}`;
};

const startClock = (seconds, isLocked = false) => {
    left = seconds;
    locked = isLocked;
    if (chip) {
        chip.hidden = false;
    }
    if (safe) {
        safe.hidden = true;
    }
    paint();
    clearInterval(ticker);
    if (locked) {
        return;
    }
    ticker = setInterval(() => {
        left -= 1;
        if (left <= 0) {
            clearInterval(ticker);
            window.location.reload(); // el servidor quita el regalo vencido
            return;
        }
        paint();
    }, 1000);
};

if (header && Number(header.dataset.giftLeft) > 0) {
    startClock(Number(header.dataset.giftLeft), header.dataset.giftLocked === '1');
}

// ── Aceptar el regalo en la hoja de salida ────────────────────────────────────────────────────────
const landing = document.querySelector('[data-campaign-landing]');
let gift = null;
let onGiftOn = () => {};

document.querySelectorAll('[data-gift-accept]').forEach((button) => {
    button.addEventListener('click', async () => {
        button.disabled = true;
        try {
            const response = await fetch(button.dataset.giftUrl, {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '', Accept: 'application/json', 'Content-Type': 'application/json' },
                body: JSON.stringify({ talla: gift?.size ?? '' }),
            });
            if (!response.ok) {
                throw new Error('gift');
            }
            const data = await response.json();
            startClock(data.seconds);
            document.querySelector('[data-exit-offer]')?.setAttribute('hidden', '');
            if (landing) {
                onGiftOn(data.size);
            } else {
                window.location.reload();
            }
        } catch {
            button.disabled = false;
            button.textContent = 'No pudimos activar el regalo. Intenta de nuevo';
        }
    });
});

// ── Landing: 5 prendas, color y talla ──────────────────────────────────────────────────────────────
if (landing) {
    const units = JSON.parse(landing.querySelector('[data-cp-units]').textContent || '[]').map((variants) => ({ variants, color: null, size: null }));
    gift = JSON.parse(landing.dataset.gift || 'null');
    let giftOn = landing.dataset.giftActive === '1';
    let active = 0;
    const key = `os-campana:${location.pathname}`;
    const hero = landing.querySelector('[data-cp-hero]');
    const form = landing.querySelector('[data-cp-form]');

    try {
        (JSON.parse(localStorage.getItem(key) || '[]') || []).forEach((saved, i) => {
            if (units[i] && units[i].variants.some((v) => v.color === saved.color)) {
                units[i].color = saved.color;
                units[i].size = saved.size && units[i].variants.some((v) => v.color === saved.color && v.talla === saved.size) ? saved.size : null;
            }
        });
    } catch { /* sin avance guardado */ }

    const current = (unit) => unit.variants.find((v) => v.color === unit.color && v.talla === unit.size);
    const isReady = (unit) => Boolean(current(unit));
    const nextOpen = (from) => {
        for (let n = 1; n <= units.length; n += 1) {
            const j = (from + n) % units.length;
            if (!isReady(units[j])) {
                return j;
            }
        }
        return from;
    };

    const render = () => {
        const unit = units[active];
        const colors = [...new Map(unit.variants.map((v) => [v.color, v])).values()];
        const shown = colors.find((v) => v.color === unit.color) ?? colors[0];
        const sizes = [...new Set(unit.variants.map((v) => v.talla))].sort(bySize);
        const free = unit.variants.filter((v) => v.color === unit.color).map((v) => v.talla);

        landing.querySelector('[data-cp-active-n]').textContent = String(active + 1);
        landing.querySelector('[data-cp-color-name]').textContent = unit.color ? shown.color : 'Elige un color';
        landing.querySelector('[data-cp-colors]').innerHTML = colors.map((v) => `
            <button type="button" class="cp-dbtn os-focus" role="radio" aria-checked="${v.color === unit.color}" data-color="${esc(v.color)}" aria-label="${esc(v.color)}" title="${esc(v.color)}">
                <i class="cp-dot" style="background:${esc(v.hex)} url('${esc(v.image)}') center/cover"></i></button>`).join('');
        landing.querySelector('[data-cp-sizes]').innerHTML = sizes.map((size) => `
            <button type="button" class="cp-pill os-focus" role="radio" aria-checked="${size === unit.size}" data-size="${esc(size)}" ${unit.color && !free.includes(size) ? 'disabled' : ''}>${esc(size)}</button>`).join('');

        if (unit.color || shown) {
            hero.src = shown.image;
            hero.parentElement.style.backgroundColor = shown.hex;
            landing.querySelector('[data-cp-chip]').textContent = shown.color;
        }

        landing.querySelectorAll('[data-cp-slot]').forEach((slot, i) => {
            const u = units[i];
            const v = u.variants.find((x) => x.color === u.color);
            slot.classList.toggle('is-on', i === active);
            slot.querySelector('[data-cp-slot-dot]').style.backgroundImage = v ? `url('${v.image}')` : 'none';
            slot.querySelector('[data-cp-slot-dot]').style.backgroundColor = v ? v.hex : '#e5e1d6';
            slot.setAttribute('aria-selected', String(i === active));
        });

        const ready = units.filter(isReady).length;
        landing.querySelector('[data-cp-ready]').textContent = `${ready} ${ready === 1 ? 'lista' : 'listas'}`;
        const missing = units.length - ready;
        const submit = landing.querySelector('[data-cp-submit]');
        submit.disabled = missing > 0 || (giftOn && gift && !gift.size);
        submit.textContent = missing > 0 ? `ELIGE ${missing} ${missing === 1 ? 'PRENDA' : 'PRENDAS'} MÁS` : 'AGREGAR MI COMBO';

        if (gift && giftOn) {
            landing.querySelector('[data-cp-gift]').hidden = false;
            landing.querySelector('[data-cp-banner]').hidden = false;
            landing.querySelector('[data-cp-gift-sizes]').innerHTML = [...gift.sizes].sort(bySize).map((size) => `
                <button type="button" class="cp-pill os-focus" role="radio" aria-checked="${size === gift.size}" data-gift-size="${esc(size)}">${esc(size)}</button>`).join('');
            landing.querySelector('[data-cp-gift-input]').value = gift.size ?? '';
        }
    };

    const save = () => {
        try {
            localStorage.setItem(key, JSON.stringify(units.map((u) => ({ color: u.color, size: u.size }))));
        } catch { /* sin almacenamiento */ }
    };

    landing.addEventListener('click', (event) => {
        const slot = event.target.closest('[data-cp-slot]');
        const color = event.target.closest('[data-color]');
        const size = event.target.closest('[data-size]');
        const giftSize = event.target.closest('[data-gift-size]');
        if (slot) {
            active = Number(slot.dataset.cpSlot);
        } else if (color) {
            units[active].color = color.dataset.color;
            if (!units[active].variants.some((v) => v.color === color.dataset.color && v.talla === units[active].size)) {
                units[active].size = null;
            }
        } else if (size && !size.disabled) {
            units[active].size = size.dataset.size;
            if (isReady(units[active])) {
                active = nextOpen(active);
            }
        } else if (giftSize) {
            gift.size = giftSize.dataset.giftSize;
        } else {
            return;
        }
        save();
        render();
    });

    onGiftOn = (size) => {
        giftOn = true;
        if (gift) {
            gift.size = size || gift.size;
        }
        render();
    };

    form.addEventListener('submit', (event) => {
        const missing = units.findIndex((u) => !isReady(u));
        if (missing >= 0) {
            event.preventDefault();
            active = missing;
            render();
            return;
        }
        form.querySelector('[data-cp-inputs]').innerHTML = units.map((u) => `<input type="hidden" name="selections[]" value="${current(u).id}">`).join('');
        try { localStorage.removeItem(key); } catch { /* nada */ }
        landing.querySelector('[data-cp-submit]').disabled = true;
    });

    render();
}
