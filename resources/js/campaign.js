// Campañas (/c/{slug}): armador de la landing (5 prendas, color y talla), regalo y reloj de 5 minutos.
// El servidor manda: App\Support\CampaignRemate guarda cuándo vence el regalo; aquí solo se pinta y se envía.
const header = document.querySelector('[data-cp-header]');
const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]);
const sizeOrder = ['XS', 'S', 'M', 'L', 'XL', 'XXL'];
const bySize = (a, b) => (sizeOrder.indexOf(a.toUpperCase()) + 1 || 99) - (sizeOrder.indexOf(b.toUpperCase()) + 1 || 99);

// Fotos de cada color (tela, frente y la hoja de espaldas): se bajan en segundo plano y la foto se cambia cuando ya
// está lista, así el cambio de color es inmediato y nunca queda un cuadro en blanco.
const loaded = new Map();
const warm = (url) => {
    if (!url) {
        return Promise.resolve();
    }
    if (!loaded.has(url)) {
        const img = new Image();
        img.decoding = 'async';
        img.src = url;
        loaded.set(url, (img.decode ? img.decode() : Promise.resolve()).catch(() => {}));
    }
    return loaded.get(url);
};
const urlOf = (style) => /url\(['"]?([^'")]+)/.exec(style || '')?.[1] || '';
const swap = (img, url) => {
    if (!url || img.getAttribute('src') === url) {
        img.dataset.want = url || '';
        return;
    }
    img.dataset.want = url;
    warm(url).then(() => { if (img.dataset.want === url) img.src = url; });
};
const warmAll = (variants) => {
    const urls = [...new Set(variants.flatMap((v) => [v.front, v.image, v.fabric, urlOf(v.back), v.femaleFront, urlOf(v.femaleBack)]).filter(Boolean))];
    const go = () => urls.forEach(warm);
    'requestIdleCallback' in window ? requestIdleCallback(go, { timeout: 1500 }) : setTimeout(go, 300);
};

// ── Reloj del regalo (chip de la cabecera) ─────────────────────────────────────────────────────────
// Solo presión: el regalo nunca se pierde. 5 minutos (verde) y luego 3 minutos finales en rojo; al llegar a 0 queda
// en rojo sin número. «left» cuenta los dos tramos juntos; «extra» son los 3 minutos finales.
let left = 0;
let locked = false;
let ticker = null;
const extra = Number(header?.dataset.giftExtra || 180);

const chip = document.querySelector('[data-gift-chip]');
const safe = document.querySelector('[data-cp-safe]');
const clock = (seconds) => `${String(Math.floor(seconds / 60)).padStart(2, '0')}:${String(seconds % 60).padStart(2, '0')}`;
const paint = () => {
    if (!chip) {
        return;
    }
    const final = !locked && left <= extra;
    chip.classList.toggle('is-locked', locked);
    chip.classList.toggle('is-warn', !locked && !final && left - extra <= 60);
    chip.classList.toggle('is-hot', final);
    chip.querySelector('[data-gift-text]').textContent = locked
        ? 'REGALO ASEGURADO'
        : left <= 0 ? '¡APÚRATE!'
        : final ? `¡ÚLTIMOS! ${clock(left)}`
        : `REGALO ${clock(left - extra)}`;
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
        left = Math.max(0, left - 1);
        paint();
        if (left <= 0) {
            clearInterval(ticker); // el regalo se queda: solo termina el reloj
        }
    }, 1000);
};

if (header && header.dataset.giftOn === '1') {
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
    let viewGender = 'h';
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

        const label = (color) => color.charAt(0).toUpperCase() + color.slice(1).toLowerCase();
        landing.querySelector('[data-cp-active-n]').textContent = String(active + 1);
        const hint = landing.querySelector('[data-cp-hint]');
        hint.textContent = isReady(unit) ? `${label(unit.color)} · Talla ${unit.size}`
            : unit.color ? `${label(unit.color)} · Elige talla`
            : unit.size ? `Talla ${unit.size} · Elige color`
            : `Muestra: ${shown.color.toLowerCase()}`;
        hint.classList.toggle('is-todo', Boolean(unit.color || unit.size) && !isReady(unit));
        landing.querySelector('[data-cp-colors]').innerHTML = colors.map((v) => `
            <button type="button" class="cp-dbtn os-focus" role="radio" aria-checked="${v.color === unit.color}" data-color="${esc(v.color)}" aria-label="${esc(v.color)}" title="${esc(v.color)}">
                <i class="cp-dot" style="background:${esc(v.hex)} url('${esc(v.swatch || v.image)}') center/cover"></i><span>${esc(label(v.color))}</span></button>`).join('');
        landing.querySelector('[data-cp-sizes]').innerHTML = sizes.map((size) => `
            <button type="button" class="cp-pill os-focus" role="radio" aria-checked="${size === unit.size}" data-size="${esc(size)}" ${unit.color && !free.includes(size) ? 'disabled' : ''}>${esc(size)}</button>`).join('');

        if (shown) {
            swap(hero, shown.image);
            hero.alt = `Textura waffle en ${shown.color.toLowerCase()}`;
            hero.parentElement.style.backgroundColor = shown.hex;
            const front = landing.querySelector('[data-cp-front]');
            const modelFront = viewGender === 'm' && shown.femaleFront ? shown.femaleFront : shown.front;
            const modelBack = viewGender === 'm' && shown.femaleBack ? shown.femaleBack : shown.back;
            swap(front, modelFront);
            front.alt = `Modelo de frente con el polo en ${shown.color.toLowerCase()}`;
            const back = landing.querySelector('[data-cp-back]');
            back.setAttribute('style', modelBack || '');
            // Sin foto de espalda de ese color, no queda un cuadro vacío: se muestran tela y frente.
            landing.querySelectorAll('[data-cp-zoom]').forEach((button) => {
                button.hidden = !modelFront || (button.contains(back) && !modelBack);
            });
        }
        landing.querySelectorAll('[data-cp-gender]').forEach((button) => {
            button.setAttribute('aria-pressed', String(button.dataset.cpGender === viewGender));
        });

        landing.querySelectorAll('[data-cp-slot]').forEach((slot, i) => {
            const u = units[i];
            const v = u.variants.find((x) => x.color === u.color);
            const dot = slot.querySelector('[data-cp-slot-dot]');
            slot.classList.toggle('is-on', i === active);
            slot.classList.toggle('is-done', isReady(u));
            dot.hidden = !v;
            dot.style.background = v ? `${v.hex} url('${v.swatch || v.image}') center/cover` : '';
            slot.querySelector('[data-cp-slot-label]').textContent = String(i + 1);
            slot.setAttribute('aria-selected', String(i === active));
            slot.setAttribute('aria-label', `Prenda ${i + 1}, ${isReady(u) ? 'lista' : 'por elegir'}`);
        });

        const ready = units.filter(isReady).length;
        landing.querySelectorAll('[data-cp-ready], [data-cp-count]').forEach((el) => { el.textContent = `${ready} de ${units.length} prendas listas`; });
        const missing = units.length - ready;
        const submit = landing.querySelector('[data-cp-submit]');
        submit.classList.toggle('is-off', missing > 0 || Boolean(giftOn && gift && !gift.size));
        submit.textContent = missing === 0 ? 'CONTINUAR' : isReady(unit) ? 'SIGUIENTE PRENDA' : 'COMPLETAR PRENDA';

        // Resumen «Tu combo»: color y talla de cada prenda.
        landing.querySelector('[data-cp-summary]').innerHTML = units.map((u, i) => {
            const v = current(u);
            return `<li class="${i === active ? 'is-on' : ''}"><i style="background:${esc(v ? v.hex : '#e5e1d6')}"></i><span>Prenda ${i + 1}</span>`
                + `<span>${v ? `${esc(label(v.color))} · ${esc(v.talla)}` : u.color ? `${esc(label(u.color))} · Falta talla` : 'Por elegir'}</span></li>`;
        }).join('');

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
        const gender = event.target.closest('[data-cp-gender]');
        if (gender) {
            viewGender = gender.dataset.cpGender;
        } else if (slot) {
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

    // Guía de tallas: hoja con medidas; «Elegir talla X» se la pone a la prenda activa.
    const guide = landing.querySelector('[data-cp-guide]');
    let guideSize = null;
    const renderGuide = () => {
        const rows = [...guide.querySelectorAll('[data-cp-guide-size]')];
        if (rows.length === 0) {
            return;
        }
        const row = rows.find((r) => r.dataset.cpGuideSize === guideSize) ?? rows.find((r) => r.dataset.cpGuideSize === 'M') ?? rows[0];
        guideSize = row.dataset.cpGuideSize;
        rows.forEach((r) => r.setAttribute('aria-checked', String(r === row)));
        const values = JSON.parse(row.dataset.values);
        guide.querySelectorAll('[data-cp-guide-value]').forEach((el) => { el.textContent = values[el.dataset.cpGuideValue] ?? ''; });
        const use = guide.querySelector('[data-cp-guide-use]');
        const unit = units[active];
        const fits = unit.variants.some((v) => v.talla === guideSize && (!unit.color || v.color === unit.color));
        use.disabled = !fits;
        use.textContent = fits ? `ELEGIR TALLA ${guideSize} PARA LA PRENDA ${active + 1}` : `TALLA ${guideSize} AGOTADA EN ESTE COLOR`;
    };
    const closeGuide = () => {
        guide.hidden = true;
        document.body.style.overflow = '';
    };
    guide?.addEventListener('click', (event) => {
        const row = event.target.closest('[data-cp-guide-size]');
        if (row) {
            guideSize = row.dataset.cpGuideSize;
            renderGuide();
        } else if (event.target.closest('[data-cp-guide-use]')) {
            units[active].size = guideSize;
            if (isReady(units[active])) {
                active = nextOpen(active);
            }
            save();
            render();
            closeGuide();
        } else if (event.target === guide || event.target.closest('[data-cp-guide-close]')) {
            closeGuide();
        }
    });
    landing.querySelector('[data-cp-guide-open]')?.addEventListener('click', () => {
        guideSize = units[active].size ?? guideSize;
        renderGuide();
        guide.hidden = false;
        document.body.style.overflow = 'hidden';
        guide.querySelector('[data-cp-guide-close]')?.focus();
    });
    // Fotos del modelo ampliadas (frente y espalda del color que se ve en la tarjeta).
    const model = landing.querySelector('[data-cp-model]');
    const closeModel = () => {
        model.hidden = true;
        document.body.style.overflow = '';
    };
    landing.querySelectorAll('[data-cp-zoom]').forEach((button) => button.addEventListener('click', () => {
        const unit = units[active];
        const shown = unit.variants.find((v) => v.color === unit.color) ?? unit.variants[0];
        model.querySelector('[data-cp-model-title]').textContent = `Color ${shown.color.toLowerCase()}`;
        model.querySelector('[data-cp-model-front]').src = viewGender === 'm' && shown.femaleFront ? shown.femaleFront : shown.front;
        model.querySelector('[data-cp-model-front]').alt = `Modelo de frente con el polo en ${shown.color.toLowerCase()}`;
        model.querySelector('[data-cp-model-back]').setAttribute('style', (viewGender === 'm' && shown.femaleBack ? shown.femaleBack : shown.back) || '');
        model.hidden = false;
        document.body.style.overflow = 'hidden';
        model.querySelector('[data-cp-model-close]')?.focus();
    }));
    model?.addEventListener('click', (event) => {
        if (event.target === model || event.target.closest('[data-cp-model-close]')) {
            closeModel();
        }
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && guide && !guide.hidden) {
            closeGuide();
        }
        if (event.key === 'Escape' && model && !model.hidden) {
            closeModel();
        }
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
            landing.querySelector('[data-cp-slot].is-on')?.scrollIntoView({ behavior: 'smooth', block: 'center' });
            return;
        }
        if (giftOn && gift && !gift.size) {
            event.preventDefault();
            landing.querySelector('[data-cp-gift]')?.scrollIntoView({ behavior: 'smooth', block: 'center' });
            return;
        }
        form.querySelector('[data-cp-inputs]').innerHTML = units.map((u) => `<input type="hidden" name="selections[]" value="${current(u).id}">`).join('');
        try { localStorage.removeItem(key); } catch { /* nada */ }
        landing.querySelector('[data-cp-submit]').disabled = true;
    });

    render();
    warmAll(units.flatMap((unit) => unit.variants));
}
