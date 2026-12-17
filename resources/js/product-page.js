// Ficha de producto (web/product-show.blade.php): galería, color, talla y cantidad.
// Al elegir un color se muestran sus fotos y solo se habilitan las tallas con stock en ese color.
import { submitOnce } from './submit-once';

const page = document.querySelector('[data-pdp]');

if (page) {
    const stock = JSON.parse(page.dataset.pdpStock || '{}');
    const prices = JSON.parse(page.dataset.pdpPrices || '{}');
    const $ = (sel) => page.querySelector(sel);
    const $$ = (sel) => [...page.querySelectorAll(sel)];
    const mainImage = page.querySelector('[data-product-card-image]');
    const submitButtons = $$('[data-pdp-submit]');
    let color = $('[data-pdp-input-color]').value;
    let size = $('[data-pdp-input-size]').value;
    let qty = 1;

    const showImage = (src) => {
        if (!src || !mainImage) return;
        mainImage.src = src;
        mainImage.style.transform = '';
        $$('[data-pdp-thumb]').forEach((t) => t.classList.toggle('is-active', t.dataset.image === src));
    };

    const bindThumbs = () => $$('[data-pdp-thumb]').forEach((thumb) => {
        thumb.addEventListener('click', () => showImage(thumb.dataset.image));
    });

    const renderThumbs = (images) => {
        // Ficha de hombre: miniaturas con la foto; las demás, puntos.
        const photos = $('[data-pdp-thumbs]').hasAttribute('data-pdp-thumbs-photos');
        $('[data-pdp-thumbs]').innerHTML = images.slice(0, 5).map((src, i) => photos
            ? `<button type="button" data-pdp-thumb data-image="${src}" class="os-pdp-thumb${i === 0 ? ' is-active' : ''}" aria-label="Ver foto ${i + 1}"><img src="${src}" alt=""></button>`
            : `<button type="button" data-pdp-thumb data-image="${src}" class="os-pdp-dot${i === 0 ? ' is-active' : ''}" aria-label="Ver foto ${i + 1}"></button>`).join('');
        bindThumbs();
        toggleArrows();
    };

    // Flechas: recorren las fotos del color elegido y, al pasar la última (o la primera),
    // siguen con el color siguiente (o anterior). Los puntos solo se ven si el color tiene varias fotos.
    const colorButtons = $$('[data-pdp-color]');
    const toggleArrows = () => {
        $('[data-pdp-thumbs]').style.display = $$('[data-pdp-thumb]').length > 1 ? '' : 'none';
        const show = $$('[data-pdp-thumb]').length > 1 || colorButtons.length > 1;
        $$('[data-pdp-step]').forEach((b) => { b.style.display = show ? '' : 'none'; });
    };

    $$('[data-pdp-step]').forEach((button) => button.addEventListener('click', () => {
        const step = Number(button.dataset.pdpStep);
        const dots = $$('[data-pdp-thumb]');
        const current = dots.findIndex((d) => d.classList.contains('is-active'));
        const target = current + step;

        if (target >= 0 && target < dots.length) {
            showImage(dots[target].dataset.image);
            return;
        }

        const index = colorButtons.findIndex((b) => b.dataset.pdpColor === color);
        const nextColor = colorButtons[(index + step + colorButtons.length) % colorButtons.length];
        nextColor?.click();
        // Hacia atrás se entra por la última foto del color anterior.
        if (step < 0) {
            const last = $$('[data-pdp-thumb]').at(-1);
            if (last) showImage(last.dataset.image);
        }
    }));

    const available = (c, s) => (stock[c]?.[s] ?? 0) > 0;

    // El precio mostrado es el de la variante elegida (color + talla): el mismo que se cobra en el carrito.
    const money = (amount) => `S/ ${Number(amount).toFixed(2)}`;
    const renderPrice = () => {
        const price = prices[color]?.[size];
        const now = $('[data-pdp-price-now]');
        if (!price || !now) return;

        const onSale = price.now < price.regular;
        now.textContent = money(price.now);
        now.classList.toggle('text-[#b42318]', onSale);
        const regular = $('[data-pdp-price-regular]');
        regular.textContent = money(price.regular);
        regular.classList.toggle('hidden', !onSale);
        const badge = $('[data-pdp-price-badge]');
        badge.textContent = badge.dataset.label || `-${Math.round((1 - price.now / Math.max(price.regular, 0.01)) * 100)}%`;
        badge.classList.toggle('hidden', !onSale);
    };

    const render = () => {
        $$('[data-pdp-color]').forEach((b) => b.setAttribute('aria-checked', String(b.dataset.pdpColor === color)));
        $$('[data-pdp-color-name]').forEach((el) => { el.textContent = el.classList.contains('capitalize') ? color.toLowerCase() : color; });

        // Si la talla elegida no existe en este color, se pasa a la primera disponible.
        if (!available(color, size)) {
            size = $$('[data-pdp-size]').map((b) => b.dataset.pdpSize).find((s) => available(color, s)) ?? size;
        }

        $$('[data-pdp-size]').forEach((b) => {
            const ok = available(color, b.dataset.pdpSize);
            b.disabled = !ok;
            b.setAttribute('aria-checked', String(ok && b.dataset.pdpSize === size));
            b.title = ok ? '' : 'Agotado en este color';
        });
        $('[data-pdp-size-name]').textContent = size;
        renderPrice();

        const units = stock[color]?.[size] ?? 0;
        qty = Math.max(1, Math.min(qty, units || 1));
        $('[data-pdp-qty-value]').textContent = qty;

        const note = $('[data-pdp-stock-note]');
        note.classList.toggle('hidden', !(units > 0 && units <= 5));
        const titleCase = (text) => String(text).toLowerCase().replace(/(^|\s)\S/g, (c) => c.toUpperCase());
        note.textContent = note.dataset.format
            ? note.dataset.format.replace('{n}', units).replace('{color}', titleCase(color)).replace('{size}', size)
            : (units === 1 ? '¡Última unidad en esta talla!' : `¡Quedan solo ${units} unidades en esta talla!`);

        $('[data-pdp-input-color]').value = color;
        $('[data-pdp-input-size]').value = size;
        $('[data-pdp-input-qty]').value = qty;
        // Con prendas ya armadas se puede agregar aunque la talla actual esté agotada.
        const hasPicks = !$('[data-pdp-input-picks]')?.disabled;
        submitButtons.forEach((b) => { b.disabled = units < 1 && !hasPicks; });
        const pick = $('[data-pdp-pick]');
        if (pick) {
            const left = units - picked(color, size);
            pick.disabled = left < 1;
            pick.textContent = left < 1 && units > 0 ? `Ya sumaste todas las de ${titleCase(color)} ${size}` : '+ Sumar este color y talla a mi selección';
        }
    };

    $$('[data-pdp-color]').forEach((button) => button.addEventListener('click', () => {
        color = button.dataset.pdpColor;
        const images = JSON.parse(button.dataset.images || '[]');
        if (images.length) {
            renderThumbs(images);
            showImage(images[0]);
        }
        render();
    }));

    $$('[data-pdp-size]').forEach((button) => button.addEventListener('click', () => {
        if (button.disabled) return;
        size = button.dataset.pdpSize;
        render();
    }));

    $$('[data-pdp-qty]').forEach((button) => button.addEventListener('click', () => {
        const max = stock[color]?.[size] ?? 1;
        qty = Math.max(1, Math.min(max, qty + Number(button.dataset.pdpQty)));
        render();
    }));

    // Armar en la ficha: la clienta suma prendas de distintos colores y tallas; al llegar a la cantidad de un combo
    // de esta prenda se muestra su precio (el carrito lo aplica solo).
    const combos = JSON.parse(page.dataset.pdpCombos || '[]');
    const picksBox = $('[data-pdp-picks]');
    const pickButton = $('[data-pdp-pick]');
    let picks = [];
    const titleOf = (text) => String(text).toLowerCase().replace(/(^|\s)\S/g, (c) => c.toUpperCase());
    const picked = (c, s) => picks.find((p) => p.color === c && p.size === s)?.qty ?? 0;
    const unitPrice = (c, s) => prices[c]?.[s]?.now ?? 0;
    const submitLabels = submitButtons.map((b) => b.textContent);

    const renderPicks = () => {
        const count = picks.reduce((sum, p) => sum + p.qty, 0);
        const regular = picks.reduce((sum, p) => sum + p.qty * unitPrice(p.color, p.size), 0);
        picksBox.classList.toggle('hidden', count === 0);
        picksBox.classList.toggle('flex', count > 0);
        $('[data-pdp-picks-list]').innerHTML = picks.map((p, i) => `<li class="flex items-center gap-2 border border-[#dedbd3] bg-white py-1 pl-3 pr-1 text-[13px] font-bold">
            <i class="inline-block size-3 rounded-full border border-black/10" style="background:${page.querySelector(`[data-pdp-color="${CSS.escape(p.color)}"] span`)?.style.background || '#ccc'}"></i>
            ${titleOf(p.color)} · ${p.size}${p.qty > 1 ? ` × ${p.qty}` : ''}
            <button type="button" data-pdp-unpick="${i}" class="os-focus grid size-7 place-items-center text-[16px]" aria-label="Quitar ${titleOf(p.color)} ${p.size}">×</button></li>`).join('');
        $$('[data-pdp-unpick]').forEach((b) => b.addEventListener('click', () => {
            picks.splice(Number(b.dataset.pdpUnpick), 1);
            renderPicks();
            render();
        }));

        // El combo más grande que ya alcanza; lo que sobra va a precio normal (promedio de lo elegido).
        const reached = [...combos].reverse().find((c) => count >= c.size);
        let total = regular;
        if (reached) {
            const times = Math.floor(count / reached.size);
            total = times * reached.price + (count - times * reached.size) * (regular / count);
        }
        $('[data-pdp-picks-count]').textContent = `Tu selección: ${count} ${count === 1 ? 'prenda' : 'prendas'}`;
        $('[data-pdp-picks-total]').innerHTML = reached && total < regular
            ? `<s class="mr-1 text-[#5f5c57]">${money(regular)}</s>${money(total)}`
            : money(regular);
        const comboNote = $('[data-pdp-picks-combo]');
        comboNote.classList.toggle('hidden', !reached);
        if (reached) comboNote.textContent = `¡Combo activado! ${reached.label} · ahorras ${money(regular - total)}`;
        const next = combos.find((c) => c.size > count);
        const nextNote = $('[data-pdp-picks-next]');
        nextNote.classList.toggle('hidden', !next || count === 0);
        if (next) nextNote.textContent = `Suma ${next.size - count} más y se activa el ${next.label}`;

        const picksInput = $('[data-pdp-input-picks]');
        picksInput.disabled = count === 0;
        picksInput.value = JSON.stringify(picks.map((p) => ({ color: p.color, talla: p.size, qty: p.qty })));
        submitButtons.forEach((b, i) => {
            b.textContent = count > 0 ? (i === 0 ? `Agregar ${count} al carrito` : `Comprar ${count} ahora`) : submitLabels[i];
        });
    };

    pickButton?.addEventListener('click', () => {
        const free = (stock[color]?.[size] ?? 0) - picked(color, size);
        if (free < 1) return;
        const add = Math.min(qty, free);
        const line = picks.find((p) => p.color === color && p.size === size);
        if (line) line.qty += add; else picks.push({ color, size, qty: add });
        qty = 1;
        renderPicks();
        render();
    });

    submitOnce(page.querySelector('[data-cart-form]'));
    bindThumbs();
    toggleArrows();
    render();
}
