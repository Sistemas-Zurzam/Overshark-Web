// «Arma tu outfit» (web/outfit-proto.blade.php), portado de tienda.js del prototipo «overshark-web-completa»
// (bindOutfit): carrusel de looks que rota cada 3,2 s (se detiene con el cursor, el foco, la pestaña oculta, la pausa o
// movimiento reducido; flechas, teclado y deslizar), y el panel del look: una fila por prenda con su talla (y su color
// cuando el de la foto no está a la venta), pines numerados sobre la modelo, precio del outfit y «Comprar outfit», que
// agrega las prendas sueltas a la bolsa (POST web.cart.store, como la hoja rápida) y lleva al carrito.
const section = document.querySelector('[data-outfit]');

if (section) {
    const looks = JSON.parse(section.dataset.looks || '[]');
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content ?? '';
    const esc = (value) => String(value ?? '').replace(/[&<>"']/g, (char) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[char]));
    const money = (amount) => `S/ ${Number(amount).toFixed(2)}`;
    const stage = section.querySelector('.outfit-stage');
    const models = [...stage.querySelectorAll('.outfit-model')];
    const form = section.querySelector('form');
    const rows = form.querySelector('.outfit-rows');
    const buy = form.querySelector('[data-outfit-buy]');
    const back = stage.querySelector('.outfit-back');
    const [prev, next, pause] = stage.querySelectorAll('.outfit-arrows button');
    const progress = stage.querySelector('.outfit-progress span');
    const pins = stage.querySelector('.outfit-pins');
    const meter = form.querySelector('.outfit-meter');
    const error = form.querySelector('[data-outfit-error]');
    const motion = matchMedia('(prefers-reduced-motion: reduce)');
    const desktop = matchMedia('(min-width:1024px)');
    const length = looks.length;
    const PIN_Y = { Polos: 30, Camisas: 30, Poleras: 30, 'Baby tees': 30, Tops: 30, Jeans: 62, Pantalones: 62 };
    const KIND = { Polos: 'del polo', Camisas: 'de la camisa', Poleras: 'de la polera', 'Baby tees': 'del baby tee', Tops: 'del top', Jeans: 'del jean', Pantalones: 'del pantalón' };
    let active = Math.min(length - 1, length >= 8 ? 3 : 0);
    let focused = false; let paused = false; let hovered = false; let visible = false; let selecting = false;
    let timer; let panelTimer; let rowTimer; let touchStart; let ignoreClick = false;
    let openRow = 0;
    let picks = [];

    const kind = (item, index) => KIND[item.category] ?? (index ? 'de abajo' : 'de arriba');
    const colorOf = (index) => looks[active].items[index].colors.find((color) => color.name === picks[index].color);
    const needsSize = (index) => !picks[index].size;

    function layout() {
        models.forEach((model, index) => {
            let offset = (index - active + length) % length;
            if (offset > length / 2) offset -= length;
            const distance = Math.abs(offset);
            if (model.dataset.offset && Math.abs(Number(model.dataset.offset) - offset) > 2) {
                model.classList.add('is-wrap');
                requestAnimationFrame(() => requestAnimationFrame(() => model.classList.remove('is-wrap')));
            }
            model.dataset.offset = offset;
            model.style.setProperty('--outfit-x', `${offset * (desktop.matches ? 300 : 200)}px`);
            model.style.setProperty('--outfit-scale', distance === 0 ? 1 : distance === 1 ? 0.9 : 0.8);
            model.style.setProperty('--outfit-opacity', distance === 0 ? 1 : distance === 1 ? 0.92 : distance === 2 ? 0.55 : 0);
            model.style.zIndex = 10 - distance;
            model.tabIndex = !focused && distance <= 1 ? 0 : -1;
            model.toggleAttribute('inert', focused ? distance > 0 : distance > 2);
            model.classList.toggle('is-active', distance === 0);
        });
        section.querySelector('[data-outfit-count]').textContent = `${String(active + 1).padStart(2, '0')} / ${String(length).padStart(2, '0')}`;
    }

    function sizesMarkup(index) {
        const item = looks[active].items[index];
        const available = colorOf(index)?.sizes ?? {};
        return item.sizes.map((size) => `<button type="button" class="outfit-size" value="${esc(size)}"${available[size] ? '' : ' disabled'} aria-pressed="${picks[index].size === size}">${esc(size)}</button>`).join('');
    }

    function paintRows() {
        const items = looks[active].items;
        const missing = [...items.keys()].filter(needsSize);
        const current = openRow >= 0 ? items[openRow] : null;
        form.querySelector('[data-outfit-step]').textContent = missing.length ? `${Math.max(openRow, 0) + 1} / ${items.length}` : '✓';
        form.querySelector('[data-outfit-step-label]').textContent = !missing.length ? 'Outfit listo' : current ? `Talla ${kind(current, openRow)}` : 'Elige tus tallas';
        meter.innerHTML = items.map((item, index) => `<i${picks[index].size ? ' data-done' : ''}${index === openRow ? ' data-open' : ''}></i>`).join('');
        rows.querySelectorAll('.outfit-row').forEach((row, index) => {
            const open = index === openRow;
            row.toggleAttribute('data-open', open);
            row.toggleAttribute('data-done', Boolean(picks[index].size));
            row.querySelector('.outfit-row-head').setAttribute('aria-expanded', String(open));
            row.querySelector('.outfit-row-body').inert = !open;
            row.querySelector('[data-row-state]').innerHTML = picks[index].size ? `${esc(picks[index].size)} <span aria-hidden="true">✓</span>` : 'Talla <span aria-hidden="true">+</span>';
            const color = colorOf(index);
            row.querySelector('.outfit-row-dot').style.setProperty('--swatch', color?.hex ?? '#ccc');
            row.querySelector('[data-row-color]').textContent = color?.label ?? '';
            row.querySelector('.outfit-row-sizes').innerHTML = sizesMarkup(index);
            row.querySelectorAll('[data-swatch]').forEach((button) => button.setAttribute('aria-pressed', String(button.dataset.swatch === picks[index].color)));
        });
        pins.querySelectorAll('.outfit-pin').forEach((pin, index) => {
            pin.toggleAttribute('data-open', index === openRow);
            pin.toggleAttribute('data-done', Boolean(picks[index].size));
            pin.textContent = picks[index].size || index + 1;
        });
        const total = form.querySelector('[data-outfit-total]').textContent;
        buy.classList.toggle('is-ready', !missing.length);
        buy.innerHTML = missing.length ? `Falta la talla ${esc(kind(items[missing[0]], missing[0]))}` : `Comprar outfit · ${esc(total)} <span aria-hidden="true">→</span>`;
    }

    function openAt(index, scroll = false) {
        clearTimeout(rowTimer);
        openRow = index;
        paintRows();
        if (index >= 0 && scroll && !desktop.matches) rows.children[index].scrollIntoView({ behavior: motion.matches ? 'instant' : 'smooth', block: 'center' });
    }

    function paint() {
        const look = looks[active];
        stage.dataset.look = look.name;
        openRow = 0;
        picks = look.items.map((item) => ({ color: item.color, size: '' }));
        error.classList.add('hidden');
        form.querySelector('[data-outfit-name]').textContent = look.name;
        const total = look.items.reduce((sum, item) => sum + item.price, 0);
        const regular = look.items.reduce((sum, item) => sum + item.regular, 0);
        const saved = regular - total;
        form.querySelector('[data-outfit-count-items]').textContent = `${look.items.length} ${look.items.length === 1 ? 'prenda' : 'prendas'}`;
        form.querySelector('[data-outfit-total]').textContent = money(total);
        const regularEl = form.querySelector('[data-outfit-regular]');
        const off = form.querySelector('[data-outfit-off]');
        regularEl.hidden = off.hidden = saved <= 0.005;
        regularEl.textContent = money(regular);
        off.innerHTML = saved > 0.005 ? `<small>Ahorras</small>${Math.round((saved / regular) * 100)}%` : '';
        form.querySelector('[data-outfit-note]').textContent = saved > 0.005 ? `Ahorras ${money(saved)} con la promoción vigente.` : 'Precio regular de cada prenda.';
        rows.innerHTML = look.items.map((item, index) => {
            const swatches = item.pick_color
                ? `<div class="outfit-swatches" role="group" aria-label="Color de ${esc(item.name)}">${item.colors.map((color) => `<button type="button" class="outfit-swatch" data-swatch="${esc(color.name)}" style="--swatch:${esc(color.hex)}" title="${esc(color.label)}" aria-label="${esc(color.label)}"></button>`).join('')}<small>El color de la foto es referencial.</small></div>`
                : '';
            return `<li class="outfit-row" style="--outfit-order:${index}">
                <button type="button" class="outfit-row-head" aria-expanded="false" aria-controls="outfit-row-${index}">
                    <span class="outfit-row-thumb"><img src="${esc(item.thumb)}" width="64" height="64" alt=""><span class="outfit-row-num">${index + 1}</span>${item.deal ? `<span class="outfit-row-off">${esc(item.deal)}</span>` : ''}</span>
                    <span class="outfit-row-copy"><b>${esc(item.name)}</b>
                        <small><i class="outfit-row-dot"></i><span data-row-color></span>${item.category ? ` · ${esc(item.category)}` : ''}</small>
                        <span class="outfit-row-price"><strong>${money(item.price)}</strong>${item.deal ? ` <s>${money(item.regular)}</s>` : ''}</span></span>
                    <span class="outfit-row-state" data-row-state></span>
                </button>
                <div class="outfit-row-body" id="outfit-row-${index}"><div class="outfit-row-inner"><div class="outfit-row-pad">
                    ${swatches}
                    <div class="outfit-row-sizes" role="group" aria-label="Talla de ${esc(item.name)}"></div>
                    <a class="outfit-row-measures" href="${esc(item.url)}" target="_blank" rel="noopener">Ver prenda <span aria-hidden="true">↗</span></a>
                </div></div></div>
            </li>`;
        }).join('');
        pins.innerHTML = look.items.map((item, index) => `<button type="button" class="outfit-pin" tabindex="-1" data-pin="${index}" style="--pin-y:${PIN_Y[item.category] ?? (index ? 62 : 30)}%">${index + 1}</button>`).join('');
        pins.hidden = false;
        paintRows();
        rows.inert = false;
        rows.classList.remove('is-out');
        rows.classList.add('is-in');
        buy.disabled = false;
    }

    rows.addEventListener('click', (event) => {
        const row = event.target.closest('.outfit-row');
        if (!row) return;
        const index = [...rows.children].indexOf(row);
        if (event.target.closest('.outfit-row-head')) { openAt(openRow === index ? -1 : index); return; }
        const swatch = event.target.closest('[data-swatch]');
        if (swatch) {
            selecting = true;
            restart();
            clearTimeout(rowTimer);
            picks[index].color = swatch.dataset.swatch;
            if (!colorOf(index)?.sizes[picks[index].size]) picks[index].size = '';
            paintRows();
            return;
        }
        const size = event.target.closest('.outfit-size');
        if (size && !size.disabled) {
            selecting = true;
            restart();
            picks[index].size = size.value;
            error.classList.add('hidden');
            const nextMissing = [...looks[active].items.keys()].find(needsSize);
            paintRows();
            row.querySelector(`.outfit-size[value="${CSS.escape(size.value)}"]`)?.focus({ preventScroll: true });
            clearTimeout(rowTimer);
            rowTimer = setTimeout(() => {
                openAt(nextMissing ?? -1, true);
                (nextMissing === undefined ? buy : rows.children[nextMissing].querySelector('.outfit-size:not(:disabled)'))?.focus({ preventScroll: true });
            }, motion.matches ? 0 : 280);
        }
    });
    const hot = (index, on) => pins.querySelector(`[data-pin="${index}"]`)?.toggleAttribute('data-hot', on);
    rows.addEventListener('pointerover', (event) => { const row = event.target.closest('.outfit-row'); if (row) hot([...rows.children].indexOf(row), true); });
    rows.addEventListener('pointerout', (event) => { const row = event.target.closest('.outfit-row'); if (row && !row.contains(event.relatedTarget)) hot([...rows.children].indexOf(row), false); });
    pins.addEventListener('click', (event) => {
        const pin = event.target.closest('.outfit-pin');
        if (!pin) return;
        event.stopPropagation();
        const index = Number(pin.dataset.pin);
        openAt(index, true);
        rows.children[index].querySelector('.outfit-size:not(:disabled)')?.focus({ preventScroll: true });
    });
    form.querySelector('[data-outfit-all]').addEventListener('click', () => {
        if (focused) focusLook(false);
        else models[active].focus({ preventScroll: true });
        stage.scrollIntoView({ behavior: motion.matches ? 'instant' : 'smooth', block: 'start' });
    });

    function restart() {
        clearTimeout(timer);
        const running = visible && !document.hidden && !hovered && !focused && !paused && !selecting && !motion.matches && !section.contains(document.activeElement);
        stage.toggleAttribute('data-playing', running);
        if (running) {
            const remaining = 3200 - Number(progress.getAnimations()[0]?.currentTime || 0);
            timer = setTimeout(() => move(active + 1), Math.max(16, remaining));
        }
    }

    function move(index) {
        const nextIndex = (index + length) % length;
        if (focused || nextIndex === active) return;
        clearTimeout(rowTimer);
        selecting = false;
        active = nextIndex;
        progress.getAnimations().forEach((animation) => { animation.currentTime = 0; });
        stage.classList.remove('is-moving');
        layout();
        clearTimeout(panelTimer);
        rows.classList.remove('is-in');
        if (motion.matches) paint();
        else {
            void stage.offsetWidth;
            stage.classList.add('is-moving');
            rows.classList.add('is-out');
            rows.inert = true;
            pins.hidden = true;
            buy.disabled = true;
            panelTimer = setTimeout(paint, 420);
        }
        restart();
    }

    function focusLook(value) {
        focused = value;
        stage.classList.toggle('is-focus', value);
        back.hidden = !value;
        stage.querySelector('.outfit-arrows').toggleAttribute('inert', value);
        layout();
        (value ? back : models[active]).focus({ preventScroll: true });
        restart();
    }

    models.forEach((model, index) => model.addEventListener('click', () => {
        if (ignoreClick) return;
        if (index !== active) move(index);
        focusLook(true);
    }));
    back.addEventListener('click', () => focusLook(false));
    prev.addEventListener('click', () => move(active - 1));
    next.addEventListener('click', () => move(active + 1));
    pause.addEventListener('click', () => {
        paused = !paused;
        pause.textContent = paused ? '▶' : 'Ⅱ';
        pause.setAttribute('aria-label', paused ? 'Reanudar carrusel' : 'Pausar carrusel');
        restart();
    });
    stage.addEventListener('animationend', (event) => { if (event.animationName === 'outfit-blur') stage.classList.remove('is-moving'); });
    section.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && focused) focusLook(false);
        if (!stage.contains(event.target) || focused || !['ArrowLeft', 'ArrowRight'].includes(event.key)) return;
        event.preventDefault();
        move(active + (event.key === 'ArrowRight' ? 1 : -1));
        models[active].focus({ preventScroll: true });
    });
    stage.addEventListener('pointerenter', (event) => { if (event.pointerType === 'mouse') { hovered = true; restart(); } });
    stage.addEventListener('pointerleave', (event) => { if (event.pointerType === 'mouse') { hovered = false; restart(); } });
    stage.addEventListener('pointerdown', (event) => { if (!focused && event.pointerType !== 'mouse') touchStart = [event.clientX, event.clientY]; });
    const resetDrag = () => {
        touchStart = undefined;
        stage.classList.remove('is-dragging');
        stage.style.removeProperty('--outfit-drag');
    };
    stage.addEventListener('pointermove', (event) => {
        if (!touchStart || motion.matches) return;
        const dx = event.clientX - touchStart[0];
        if (Math.abs(dx) < 8 || Math.abs(dx) <= Math.abs(event.clientY - touchStart[1])) return;
        stage.classList.add('is-dragging');
        stage.style.setProperty('--outfit-drag', `${Math.max(-120, Math.min(120, dx))}px`);
    });
    stage.addEventListener('pointercancel', resetDrag);
    stage.addEventListener('pointerup', (event) => {
        if (!touchStart) return;
        const [x, y] = touchStart;
        resetDrag();
        const dx = event.clientX - x;
        if (Math.abs(dx) > 40 && Math.abs(dx) > Math.abs(event.clientY - y)) {
            ignoreClick = true;
            move(active + (dx < 0 ? 1 : -1));
            setTimeout(() => { ignoreClick = false; }, 0);
        }
    });
    section.addEventListener('focusin', restart);
    section.addEventListener('focusout', () => queueMicrotask(restart));
    document.addEventListener('visibilitychange', restart);
    desktop.addEventListener('change', layout);
    motion.addEventListener('change', () => {
        if (motion.matches && buy.disabled) { clearTimeout(panelTimer); paint(); }
        restart();
    });
    new IntersectionObserver(([entry]) => { visible = entry.isIntersecting && entry.intersectionRatio >= 0.4; restart(); }, { threshold: 0.4 }).observe(stage);

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (buy.disabled) return;
        const pending = looks[active].items.findIndex((item, index) => needsSize(index));
        if (pending >= 0) {
            openAt(pending, true);
            rows.children[pending].classList.remove('is-nudge');
            void rows.offsetWidth;
            rows.children[pending].classList.add('is-nudge');
            rows.children[pending].querySelector('.outfit-size:not(:disabled)')?.focus({ preventScroll: true });
            return;
        }
        buy.disabled = true;
        try {
            for (const [index, item] of looks[active].items.entries()) {
                const variant = colorOf(index)?.sizes[picks[index].size];
                const body = new FormData();
                body.append('producto_id', variant);
                body.append('color', picks[index].color);
                body.append('talla', picks[index].size);
                body.append('qty', 1);
                const response = await fetch(section.dataset.cart, { method: 'POST', body, headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf } });
                if (!response.ok) {
                    const data = await response.json().catch(() => ({}));
                    throw new Error(data.message ?? `No pudimos agregar ${item.name}. Elige otra talla o color.`);
                }
            }
            window.location.href = section.dataset.bag;
        } catch (failure) {
            error.textContent = failure.message;
            error.classList.remove('hidden');
            buy.disabled = false;
        }
    });

    layout();
    paint();
}
