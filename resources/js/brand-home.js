// Portada de marca (web/partials/brand-home.blade.php), portado de tienda.js del prototipo «overshark-web-completa»:
// · Perchero: con el cursor la prenda se abre (gira de lado a de frente) y las vecinas se mecen; en táctil el primer
//   toque la abre y el segundo abre la hoja rápida de talla y color (data-quick-add, resources/js/shop.js).
// · Outfit (Girls y Bravos): las modelos rotan cada 3 s y los pines muestran las prendas del look del centro.
const reduced = matchMedia('(prefers-reduced-motion: reduce)');
let lastPointer = 'mouse';
addEventListener('pointerdown', (event) => { lastPointer = event.pointerType; }, true);

document.querySelectorAll('[data-os-rack]').forEach((rack) => {
    const list = rack.querySelector('.os-rack-list');
    const items = [...list.children];
    const firstInStock = items.find((item) => !item.classList.contains('is-soldout'));
    let selected;

    const open = (item) => {
        if (!item || selected === item) return;
        const origin = items.indexOf(selected || item);
        selected?.removeAttribute('data-open');
        selected = item;
        item.setAttribute('data-open', '');
        if (reduced.matches || !rack.hasAttribute('data-os-rack-entered')) return;
        items.forEach((neighbor, index) => {
            const distance = index - origin;
            if (!distance || Math.abs(distance) > 3) return;
            const garment = neighbor.querySelector('.os-rack-garment');
            garment.style.setProperty('--kick-dir', Math.sign(distance));
            garment.classList.remove('is-kick');
            void garment.offsetWidth;
            garment.classList.add('is-kick');
        });
    };
    const center = (item) => {
        if (list.scrollWidth <= list.clientWidth) return;
        const x = item.getBoundingClientRect().left - list.getBoundingClientRect().left + list.scrollLeft;
        list.scrollTo({ left: x + (item.offsetWidth - list.clientWidth) / 2, behavior: reduced.matches ? 'instant' : 'smooth' });
    };

    items.forEach((item) => {
        const piece = item.querySelector('.os-rack-piece');
        item.addEventListener('pointerenter', (event) => { if (event.pointerType === 'mouse') open(item); });
        piece.addEventListener('focus', () => { if (piece.matches(':focus-visible')) open(item); });
        // En táctil el primer toque solo abre la prenda; la hoja rápida (shop.js) se abre con el segundo.
        piece.addEventListener('click', (event) => {
            if (event.detail !== 0 && lastPointer !== 'mouse' && selected !== item) {
                event.stopImmediatePropagation();
                event.preventDefault();
                open(item);
                center(item);
            }
        }, true);
    });
    list.addEventListener('pointerleave', (event) => { if (event.pointerType === 'mouse') open(firstInStock); });
    list.addEventListener('transitionend', (event) => {
        if (event.propertyName === 'flex-basis' && event.target === selected && lastPointer !== 'mouse') center(selected);
    });
    list.addEventListener('animationend', (event) => {
        if (event.animationName === 'rack-kick') event.target.classList.remove('is-kick');
    });
    open(firstInStock);

    if (typeof IntersectionObserver === 'undefined') return;
    new IntersectionObserver(([entry]) => {
        rack.toggleAttribute('data-os-rack-visible', entry.isIntersecting);
        if (entry.isIntersecting && !rack.hasAttribute('data-os-rack-entered')) rack.setAttribute('data-os-rack-entered', '');
    }, { threshold: 0.2 }).observe(rack);
});

// Ficha del perchero (prototipo, tienda.js openRackInfo/bindRackForm): foto colgada, tela y corte del diseño, y los
// colores, tallas, stock y precio reales de /productos/{id}/rapido. Agrega al carrito como la hoja rápida (shop.js).
const rackDialog = document.querySelector('[data-rack-dialog]');
const csrf = document.querySelector('meta[name="csrf-token"]')?.content ?? '';
const esc = (value) => String(value ?? '').replace(/[&<>"']/g, (char) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[char]));
const rackRequests = new Map();
const rackProduct = (id) => {
    if (!rackRequests.has(id)) {
        rackRequests.set(id, fetch(`/productos/${id}/rapido`, { headers: { Accept: 'application/json' } })
            .then((response) => {
                if (!response.ok) throw new Error('Producto no disponible');
                return response.json();
            }).catch((error) => {
                rackRequests.delete(id);
                throw error;
            }));
    }
    return rackRequests.get(id);
};
let rackOpening = 0;

const openRackInfo = async (garment, trigger) => {
    const opening = ++rackOpening;
    rackDialog.innerHTML = `<div class="rack-info-media"><img src="${esc(garment.photo)}" alt="" width="320" height="340"></div><div class="rack-info-body"><h2 id="rack-info-title">${esc(garment.name)}</h2><p role="status">Cargando colores y tallas…</p><button type="button" data-rack-close>Cerrar</button></div>`;
    rackDialog.querySelector('[data-rack-close]').addEventListener('click', () => rackDialog.close());
    if (!rackDialog.open) rackDialog.showModal();
    let product;
    try {
        product = await rackProduct(garment.id);
    } catch {
        if (opening === rackOpening && rackDialog.open) {
            rackDialog.querySelector('.rack-info-body').innerHTML = `<h2 id="rack-info-title">${esc(garment.name)}</h2><p role="alert">Esta prenda no está disponible por ahora.</p><button type="button" data-rack-close>Cerrar</button>`;
            rackDialog.querySelector('[data-rack-close]').addEventListener('click', () => rackDialog.close());
        }
        return;
    }
    if (opening !== rackOpening || !rackDialog.open) return;
    const discounted = product.regular && product.regular !== product.price;
    const crossedPrice = discounted ? product.regular : garment.regular_price;
    const examplePrice = !discounted && garment.regular_price_example && crossedPrice;
    const preferred = product.colors.find((color) => color.name.toUpperCase().startsWith(garment.color)) ?? product.colors[0];

    rackDialog.innerHTML = `<div class="rack-info-media">
            <img data-rack-photo src="${esc(garment.photo)}" alt="${esc(garment.name)}, vista frontal" width="320" height="340">
            ${garment.tag ? `<span class="rack-info-badge">${esc(garment.tag)}</span>` : ''}
        </div>
        <div class="rack-info-body">
            <div class="rack-info-top"><p class="eyebrow">${esc(garment.eyebrow)}</p><button type="button" class="plain" data-rack-close>Cerrar</button></div>
            <h2 id="rack-info-title">${esc(garment.name)}</h2>
            <p class="rack-info-price">${crossedPrice ? `<s${examplePrice ? ' title="Precio de ejemplo, pendiente de validación"' : ''}>${esc(crossedPrice)}</s> ` : ''}<strong>${esc(product.price)}</strong></p>
            ${examplePrice ? '<p class="rack-info-price-note">Precio tachado de ejemplo, pendiente de validación.</p>' : ''}
            ${garment.text ? `<p class="rack-info-text">${esc(garment.text)}</p>` : ''}
            <dl class="rack-info-specs">
                ${garment.fabric ? `<div><dt>Tela</dt><dd>${esc(garment.fabric)}</dd></div>` : ''}
                ${garment.fit ? `<div><dt>Corte</dt><dd>${esc(garment.fit)}</dd></div>` : ''}
            </dl>
            <form class="rack-info-form" novalidate>
                <fieldset class="rack-info-colors"><legend>Color: <b data-rack-color-name></b></legend><div class="rack-swatches">${product.colors.map((color) =>
                    `<label class="rack-swatch" title="${esc(color.label)}"><input type="radio" name="rack-color" value="${esc(color.name)}"><span style="background:${esc(color.hex)}"></span><i class="sr-only">${esc(color.label)}</i></label>`).join('')}</div></fieldset>
                <fieldset class="rack-info-sizes"><legend>Talla</legend><div class="rack-size-list">${product.sizes.map((size) =>
                    `<label class="rack-size"><input type="radio" name="rack-size" value="${esc(size)}"><span>${esc(size)}</span></label>`).join('')}</div></fieldset>
                <div class="rack-info-buy">
                    <div class="rack-qty" role="group" aria-label="Cantidad"><button type="button" data-qty="-1" aria-label="Quitar uno">−</button><output name="qty">1</output><button type="button" data-qty="1" aria-label="Agregar uno">+</button></div>
                    <button type="submit" class="button primary">Agregar al carrito</button>
                </div>
                <p class="rack-info-error" role="alert" hidden>Elige una talla.</p>
            </form>
            <p class="rack-info-note">${product.combo ? `También en combo: ${esc(product.combo)}. ` : ''}<a href="${esc(product.url)}">Ver ficha completa →</a></p>
        </div>`;

    const form = rackDialog.querySelector('form');
    const colorInputs = [...form.querySelectorAll('[name="rack-color"]')];
    const sizeInputs = [...form.querySelectorAll('[name="rack-size"]')];
    const error = form.querySelector('.rack-info-error');
    const photo = rackDialog.querySelector('[data-rack-photo]');
    const colorOf = () => product.colors.find((color) => color.name === form.elements['rack-color'].value);
    let qty = 1;
    const max = () => Math.min(12, colorOf()?.stock[form.elements['rack-size'].value] ?? 12);
    const refresh = () => {
        const color = colorOf();
        form.querySelector('[data-rack-color-name]').textContent = color?.label ?? '';
        // La foto colgada es la del color del diseño; con otro color se muestra la foto de ese color.
        photo.src = color === preferred ? garment.photo : (color?.image ?? garment.photo);
        sizeInputs.forEach((input) => {
            input.disabled = !(color?.stock[input.value] > 0);
            if (input.disabled && input.checked) input.checked = false;
        });
        qty = Math.max(1, Math.min(qty, max()));
        form.elements.qty.value = qty;
        form.querySelector('[data-qty="-1"]').disabled = qty <= 1;
        form.querySelector('[data-qty="1"]').disabled = qty >= max();
    };
    const start = colorInputs.find((input) => input.value === preferred?.name);
    if (start) start.checked = true;
    form.addEventListener('change', () => { error.hidden = true; refresh(); });
    form.querySelectorAll('[data-qty]').forEach((button) => button.addEventListener('click', () => {
        qty += Number(button.dataset.qty);
        refresh();
    }));
    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        const size = form.elements['rack-size'].value;
        if (!size) {
            error.textContent = 'Elige una talla.';
            error.hidden = false;
            form.querySelector('.rack-size input:not(:disabled)')?.focus();
            return;
        }
        const submit = form.querySelector('[type="submit"]');
        const submitLabel = submit.textContent;
        submit.disabled = true;
        submit.textContent = 'Agregando…';
        const body = new FormData();
        body.append('producto_id', product.id);
        body.append('color', form.elements['rack-color'].value);
        body.append('talla', size);
        body.append('qty', qty);
        body.append('fast', '1');
        try {
            const added = await fetch(product.action, { method: 'POST', body, headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf } });
            const data = await added.json();
            if (!added.ok) {
                error.textContent = data.message ?? 'No pudimos agregar la prenda. Inténtalo de nuevo.';
                error.hidden = false;
                return;
            }
            rackDialog.close();
            window.osShop?.showToast(data.message);
            if (data.cart) window.osShop?.updateCart(data.cart);
            else window.osShop?.refreshCart();
        } catch {
            error.textContent = 'No pudimos conectar con la tienda. Inténtalo de nuevo.';
            error.hidden = false;
        } finally {
            submit.disabled = false;
            submit.textContent = submitLabel;
        }
    });
    rackDialog.querySelector('[data-rack-close]').addEventListener('click', () => rackDialog.close());
    rackDialog.addEventListener('close', () => { if (trigger?.isConnected) trigger.focus({ preventScroll: true }); }, { once: true });
    refresh();
    rackDialog.showModal();
};

if (rackDialog) {
    rackDialog.addEventListener('close', () => { rackOpening++; });
    rackDialog.addEventListener('click', (event) => { if (event.target === rackDialog) rackDialog.close(); });
    document.querySelectorAll('[data-rack-info]').forEach((piece) => {
        piece.addEventListener('click', () => openRackInfo(JSON.parse(piece.dataset.rackInfo), piece));
        piece.addEventListener('pointerenter', (event) => {
            if (event.pointerType === 'mouse') rackProduct(JSON.parse(piece.dataset.rackInfo).id).catch(() => {});
        }, { once: true });
    });
}

document.querySelectorAll('[data-outfit-teaser]').forEach((teaser) => {
    const stage = teaser.querySelector('.girls-outfit-stage');
    const models = [...stage.querySelectorAll('.girls-outfit-model')];
    const labels = [...stage.querySelectorAll('.girls-outfit-pin > span')];
    const looks = JSON.parse(teaser.dataset.looks || '[]');
    let active = 0;
    let timer;

    const rotate = () => {
        if (document.hidden || stage.matches(':hover, :focus-within')) return;
        active = (active + 1) % models.length;
        models.forEach((model, index) => {
            const offset = (index - active + models.length) % models.length;
            model.dataset.slot = { 0: 'center', 1: 'right', [models.length - 1]: 'left', [models.length - 2]: 'far-left' }[offset] || 'off';
        });
        (looks[active % looks.length] || []).forEach((text, index) => { if (labels[index]) labels[index].textContent = text; });
    };

    new IntersectionObserver(([entry]) => {
        clearInterval(timer);
        if (!entry.isIntersecting) return;
        teaser.setAttribute('data-entered', '');
        if (!reduced.matches && models.length > 1) timer = setInterval(rotate, 3000);
    }, { threshold: 0.12 }).observe(teaser);
});

// Tienda (web/search.blade.php): en celular el botón «Filtros» abre la tarjeta de filtros y «Ver resultados» la cierra;
// el precio máximo se aplica al salir del campo.
document.querySelectorAll('[data-catalog-toggle]').forEach((toggle) => {
    const filters = document.getElementById(toggle.getAttribute('aria-controls'));
    if (!filters) return;
    const setOpen = (open) => {
        filters.toggleAttribute('data-open', open);
        toggle.setAttribute('aria-expanded', String(open));
    };
    toggle.addEventListener('click', () => setOpen(!filters.hasAttribute('data-open')));
    filters.querySelector('[data-show-results]')?.addEventListener('click', () => { setOpen(false); toggle.focus(); });
});
document.querySelectorAll('.bh input[data-auto-submit]').forEach((input) => {
    input.addEventListener('change', () => { if (input.validity.valid) input.form.requestSubmit(); });
});

// Camisero Waffle destacado: el tono elegido muestra su cuadrante (lámina 2 × 2: 4 tonos por lámina, de izquierda a derecha y de arriba abajo).
document.querySelectorAll('[data-camisero-waffle]').forEach((card) => {
    const select = card.querySelector('[data-cw-select]');
    const view = card.querySelector('[data-cw-view]');
    if (!select || !view) return;
    select.addEventListener('change', () => {
        const i = select.selectedIndex;
        view.style.backgroundImage = `var(--cw-${Math.floor(i / 4)})`;
        view.style.backgroundPosition = `${i % 2 ? '99.6%' : '0.4%'} ${i % 4 >= 2 ? '99.7%' : '0.3%'}`;
        view.setAttribute('aria-label', view.getAttribute('aria-label').replace(/,[^,]*$/, `, ${select.value.split(' ·')[0]}`));
    });
});
