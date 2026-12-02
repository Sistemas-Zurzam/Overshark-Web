// Detalle de combo (web/combo-show.blade.php): cada unidad elige color y talla (y producto, en combos
// de elección). Primero el color; las tallas sin stock en ese color quedan deshabilitadas. La foto, el
// texto de la unidad y el resumen "Tu combo" se actualizan al instante.
//
// Armador de Overshark (data-combo-v2, partials/combo-builder-hombre.blade.php): las prendas empiezan
// sin talla («Falta talla» → «✓ Lista»), el botón se activa al completar todas, «Usar talla y color de la
// prenda 1 en las vacías» y el avance se guarda en este equipo (localStorage por combo).
import { productTitle } from './product-name';
const form = document.querySelector('[data-combo-builder]');

if (form) {
    const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]);
    const title = productTitle;
    const sizeOrder = ['XS', 'S', 'M', 'L', 'XL', 'XXL'];
    const bySize = (a, b) => (sizeOrder.indexOf(a.toUpperCase()) + 1 || 99) - (sizeOrder.indexOf(b.toUpperCase()) + 1 || 99);
    const summary = document.querySelector('[data-combo-summary]');
    const v2 = form.hasAttribute('data-combo-v2');
    const storageKey = `os-combo-avance:${form.dataset.comboKey || location.pathname}`;
    const units = [];

    const readSaved = () => {
        try { return JSON.parse(localStorage.getItem(storageKey) || '[]'); } catch { return []; }
    };
    const save = () => {
        if (!v2) return;
        try {
            localStorage.setItem(storageKey, JSON.stringify(units.map((unit) => ({
                producto: unit.product?.value ?? null, color: unit.color ?? null, talla: unit.size ?? null,
            }))));
        } catch { /* sin almacenamiento: el avance no se guarda */ }
    };
    const saved = v2 && !form.querySelector('[data-combo-unit][data-chosen]') ? readSaved() : [];

    form.querySelectorAll('[data-combo-unit]').forEach((element, index) => {
        const variants = JSON.parse(element.dataset.variants || '[]');
        const input = element.querySelector('[data-combo-variant]');
        const product = element.querySelector('[data-combo-product]');
        const chosenBefore = variants.find((v) => String(v.id) === input.value);
        const start = chosenBefore ?? variants[0];
        const unit = { element, variants, input, product, color: start?.color, size: v2 && !chosenBefore ? null : start?.talla };

        const memory = saved[index];
        if (memory) {
            if (product && memory.producto && variants.some((v) => v.producto === memory.producto)) product.value = memory.producto;
            if (memory.color) unit.color = memory.color;
            if (memory.talla) unit.size = memory.talla;
        }

        unit.pool = () => variants.filter((v) => !product || v.producto === product.value);
        unit.current = () => unit.pool().find((v) => v.color === unit.color && v.talla === unit.size);

        unit.render = () => {
            const pool = unit.pool();
            const colors = [...new Map(pool.map((v) => [v.color, v])).values()];
            if (!colors.some((v) => v.color === unit.color)) unit.color = colors[0]?.color;
            const sizes = [...new Set(pool.map((v) => v.talla))].sort(bySize);
            const sizesForColor = pool.filter((v) => v.color === unit.color).map((v) => v.talla);
            if (!sizesForColor.includes(unit.size)) unit.size = v2 ? null : [...sizesForColor].sort(bySize)[0];

            element.querySelector('[data-combo-colors]').innerHTML = colors.map((v) => v2
                ? `<button type="button" role="radio" aria-checked="${v.color === unit.color}" class="os-combo-sw os-focus" data-color="${esc(v.color)}" aria-label="Color ${esc(title(v.color))}" title="${esc(title(v.color))}"><span style="background: ${esc(v.hex)}"></span></button>`
                : `<button type="button" role="radio" aria-checked="${v.color === unit.color}" class="os-bpdp-swatch os-focus !h-7 !w-7" style="--sw: ${esc(v.hex)}" data-color="${esc(v.color)}" aria-label="Color ${esc(title(v.color))}" title="${esc(title(v.color))}"></button>`).join('');
            element.querySelector('[data-combo-sizes]').innerHTML = sizes.map((size) => `
                <button type="button" role="radio" aria-checked="${size === unit.size}" class="${v2 ? 'os-combo-size' : 'os-bpdp-size !h-10 !min-w-11'} os-focus" data-size="${esc(size)}" ${sizesForColor.includes(size) ? '' : 'disabled title="Agotada en este color"'}>${esc(size)}</button>`).join('');

            const chosen = unit.current();
            const shown = chosen ?? pool.find((v) => v.color === unit.color);
            input.value = chosen?.id ?? '';
            element.querySelector('[data-combo-choice]').textContent = chosen ? `${title(chosen.color)} · Talla ${chosen.talla}` : 'Elige color y talla';
            if (shown?.image) element.querySelector('[data-combo-photo]').src = shown.image;
            const name = element.querySelector('[data-combo-name]');
            if (name && shown) name.textContent = title(shown.producto);
            const status = element.querySelector('[data-combo-status]');
            if (status) {
                status.textContent = chosen ? '✓ Lista' : 'Falta talla';
                status.style.color = chosen ? '#127a4b' : '#8a4b00';
            }
            element.classList.toggle('is-ready', Boolean(chosen));
            renderSummary();
        };

        element.addEventListener('click', (event) => {
            const color = event.target.closest('[data-color]');
            const size = event.target.closest('[data-size]');
            if (color) unit.color = color.dataset.color;
            else if (size && !size.disabled) unit.size = size.dataset.size;
            else return;
            unit.render();
            save();
        });
        product?.addEventListener('change', () => { unit.render(); save(); });
        units.push(unit);
    });

    function renderSummary() {
        renderProgress();
        if (!summary || units.length === 0) return;
        summary.innerHTML = units.map((unit) => {
            const chosen = unit.current();
            return `<li class="flex items-center gap-3">
                <span class="h-4 w-4 shrink-0 rounded-full shadow-[inset_0_0_0_1px_rgb(11_16_21/15%)]" style="background:${esc(chosen?.hex ?? '#e5e7eb')}" aria-hidden="true"></span>
                <span class="min-w-0 flex-1 truncate font-semibold">${esc(title(chosen?.producto ?? 'Prenda'))}</span>
                <span class="shrink-0 text-[#545966]">${chosen ? `${esc(title(chosen.color))} · ${esc(chosen.talla)}` : 'Por elegir'}</span>
            </li>`;
        }).join('');
    }

    // Avance «Llevas 3 de 9 prendas»: barra y botón (deshabilitado hasta completar todas).
    function renderProgress() {
        if (!v2) return;
        const total = units.length;
        const ready = units.filter((unit) => unit.input.value).length;
        document.querySelectorAll('[data-combo-progress-text]').forEach((el) => {
            el.textContent = `Llevas ${ready} de ${total} ${total === 1 ? 'prenda' : 'prendas'}`;
        });
        document.querySelectorAll('[data-combo-progress-fill]').forEach((el) => { el.style.width = `${total ? (ready / total) * 100 : 0}%`; });
        const missing = total - ready;
        document.querySelectorAll('[data-combo-submit]').forEach((button) => {
            button.disabled = missing > 0;
            if (!button.dataset.label) button.dataset.label = button.textContent;
            button.textContent = missing > 0 ? `Elige ${missing} ${missing === 1 ? 'prenda' : 'prendas'} más` : button.dataset.label;
        });
        if (missing === 0) form.querySelector('[data-combo-error]')?.classList.add('hidden');
    }

    // "Usar la misma elección en todas": copia la primera unidad de la prenda a las demás.
    form.querySelectorAll('[data-combo-slot]').forEach((slot) => {
        slot.querySelector('[data-combo-copy]')?.addEventListener('click', () => {
            const slotUnits = units.filter((unit) => slot.contains(unit.element));
            const [first, ...rest] = slotUnits;
            rest.forEach((unit) => {
                if (unit.product && first.product) unit.product.value = first.product.value;
                unit.color = first.color;
                unit.size = first.size;
                unit.render();
            });
        });
    });

    // «Usar talla y color de la prenda 1 en las vacías»: solo las que aún no tienen talla; si ese color
    // o talla no existe en otra prenda, queda vacía.
    document.querySelector('[data-combo-fill]')?.addEventListener('click', () => {
        const [first, ...rest] = units;
        const error = form.querySelector('[data-combo-error]');
        if (!first?.input.value) {
            error.textContent = 'Primero elige color y talla de la prenda 1.';
            error.classList.remove('hidden');
            first?.element.scrollIntoView({ behavior: 'smooth', block: 'center' });
            return;
        }
        rest.filter((unit) => !unit.input.value).forEach((unit) => {
            if (unit.pool().some((v) => v.color === first.color)) unit.color = first.color;
            unit.size = first.size;
            unit.render();
        });
        save();
    });

    form.addEventListener('submit', (event) => {
        const missing = units.find((unit) => !unit.input.value);
        const error = form.querySelector('[data-combo-error]');
        if (missing) {
            event.preventDefault();
            error.textContent = 'Completa el color y la talla de cada prenda.';
            error.classList.remove('hidden');
            missing.element.scrollIntoView({ behavior: 'smooth', block: 'center' });
            return;
        }
        try { localStorage.removeItem(storageKey); } catch { /* nada */ }
        document.querySelectorAll('[data-combo-submit]').forEach((button) => { button.disabled = true; });
    });

    units.forEach((unit) => unit.render());
}
