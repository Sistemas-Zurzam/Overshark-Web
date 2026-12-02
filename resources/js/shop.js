// Flujo de compra (Figma «11 · Flujo del cliente»): hoja rápida «Agregar», aviso «agregado a tu pedido», barra de pedido
// fija y selectores de color/talla del carrito. Vista: web/partials/shop-overlays.blade.php y web/checkout/cart.blade.php.
const modal = document.querySelector('[data-quick-modal]');
const toast = document.querySelector('[data-added-toast]');
const csrf = document.querySelector('meta[name="csrf-token"]')?.content ?? '';
let toastTimer = 0;

const showToast = (text) => {
    if (!toast) {
        return;
    }
    toast.querySelector('[data-added-text]').textContent = text;
    toast.hidden = false;
    clearTimeout(toastTimer);
    toastTimer = setTimeout(() => { toast.hidden = true; }, 3500);
};

// Barra de pedido y total del menú con el estado que devuelve el servidor (App\Support\CartPricing::bar()).
const updateCart = (cart) => {
    document.querySelectorAll('[data-nav-total]').forEach((el) => {
        el.textContent = cart.total_label.replace(' ', '');
        el.setAttribute('aria-label', `Ver mi pedido, total ${cart.total_label}`);
    });
    document.querySelectorAll('.os-nav-count, .os-mnav__count').forEach((el) => { el.textContent = cart.count; });
    const bar = document.querySelector('[data-order-bar]');
    if (!bar) {
        return;
    }
    bar.hidden = cart.count === 0;
    bar.querySelector('[data-order-count]').textContent = cart.count;
    bar.querySelector('[data-order-total]').textContent = cart.total_label;
    bar.querySelector('[data-order-text]').textContent = cart.text ?? 'Tu pedido está listo para finalizar.';
    const track = bar.querySelector('[data-order-track]');
    track.hidden = cart.progress === null;
    bar.querySelector('[data-order-fill]').style.width = `${Math.round((cart.progress ?? 0) * 100)}%`;
};

// La ficha del perchero de las portadas (resources/js/brand-home.js) usa el mismo aviso y la misma actualización.
window.osShop = { showToast, updateCart };
window.osShop.refreshCart = async () => {
    try {
        const response = await fetch('/carrito/resumen', { headers: { Accept: 'application/json' } });
        if (response.ok) updateCart(await response.json());
    } catch { /* El carrito ya se guardó; la página mostrará el total al volver a cargar. */ }
};

if (modal) {
    const form = modal.querySelector('[data-quick-form]');
    const $ = (selector) => modal.querySelector(selector);
    const state = { product: null, color: null, size: null, reload: false };

    const renderSizes = () => {
        const color = state.product.colors.find((item) => item.name === state.color);
        const box = $('[data-quick-sizes]');
        box.replaceChildren();
        if (!color.stock[state.size]) {
            state.size = state.product.sizes.find((size) => color.stock[size]) ?? null;
        }
        state.product.sizes.forEach((size) => {
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'os-quick__size os-focus';
            button.textContent = size;
            button.setAttribute('role', 'radio');
            button.setAttribute('aria-checked', String(size === state.size));
            button.disabled = !color.stock[size];
            button.addEventListener('click', () => { state.size = size; renderSizes(); });
            box.append(button);
        });
        const qty = $('[data-quick-qty]');
        qty.max = color.stock[state.size] ?? 1;
        qty.value = Math.min(Number(qty.value) || 1, Number(qty.max));
    };

    const renderColors = () => {
        const box = $('[data-quick-colors]');
        box.replaceChildren();
        state.product.colors.forEach((color) => {
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'os-quick__color os-focus';
            button.setAttribute('role', 'radio');
            button.setAttribute('aria-checked', String(color.name === state.color));
            button.setAttribute('aria-label', color.label);
            button.title = color.label;
            const dot = document.createElement('span');
            dot.style.background = color.hex;
            button.append(dot);
            button.addEventListener('click', () => {
                state.color = color.name;
                renderColors();
                renderSizes();
            });
            box.append(button);
        });
        const current = state.product.colors.find((item) => item.name === state.color);
        $('[data-quick-color-name]').textContent = current.label;
        $('[data-quick-image]').src = current.image;
        $('[data-quick-image]').alt = `${state.product.name} ${current.label}`;
    };

    const open = async (id, reload) => {
        state.reload = reload;
        $('[data-quick-error]').hidden = true;
        const response = await fetch(`/productos/${id}/rapido`, { headers: { Accept: 'application/json' } });
        if (!response.ok) {
            window.location.href = `/productos/${id}`;
            return;
        }
        const product = await response.json();
        Object.assign(state, { product, color: product.colors[0]?.name, size: null });
        $('[data-quick-eyebrow]').textContent = [product.brand, product.category].filter(Boolean).join(' · ');
        $('[data-quick-name]').textContent = product.name;
        $('[data-quick-price]').textContent = product.price;
        $('[data-quick-combo]').textContent = product.combo ?? '';
        $('[data-quick-link]').href = product.url;
        $('[data-quick-qty]').value = 1;
        renderColors();
        renderSizes();
        modal.showModal();
    };

    document.addEventListener('click', (event) => {
        const trigger = event.target.closest('[data-quick-add]');
        if (trigger) {
            event.preventDefault();
            // Desde el carrito lateral: al recargar se vuelve a abrir el panel (resources/js/app.js).
            state.reopenCart = Boolean(trigger.closest('[data-cart-drawer]'));
            open(trigger.dataset.quickAdd, trigger.hasAttribute('data-quick-reload'));
        }
    });
    modal.querySelector('[data-quick-close]').addEventListener('click', () => modal.close());
    modal.addEventListener('click', (event) => { if (event.target === modal) { modal.close(); } });
    modal.querySelectorAll('[data-quick-step]').forEach((button) => button.addEventListener('click', () => {
        const qty = $('[data-quick-qty]');
        qty.value = Math.max(1, Math.min(Number(qty.max) || 99, Number(qty.value) + Number(button.dataset.quickStep)));
    }));

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        const error = $('[data-quick-error]');
        if (!state.size) {
            error.textContent = 'Elige una talla.';
            error.hidden = false;
            return;
        }
        const submit = $('[data-quick-submit]');
        const submitLabel = submit.textContent;
        submit.disabled = true;
        submit.textContent = 'Agregando…';
        const body = new FormData();
        body.append('producto_id', state.product.id);
        body.append('color', state.color);
        body.append('talla', state.size);
        body.append('qty', $('[data-quick-qty]').value);
        body.append('fast', '1');
        try {
            const response = await fetch(state.product.action, { method: 'POST', body, headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf } });
            const data = await response.json();
            if (!response.ok) {
                error.textContent = data.message ?? 'No pudimos agregar la prenda. Inténtalo de nuevo.';
                error.hidden = false;
                return;
            }
            modal.close();
            if (state.reload) {
                if (state.reopenCart) {
                    try { sessionStorage.setItem('os-cart-reopen', '1'); } catch { /* sin almacenamiento */ }
                }
                window.location.reload();
                return;
            }
            showToast(data.message);
            if (data.cart) updateCart(data.cart);
            else window.osShop.refreshCart();
        } catch {
            error.textContent = 'No pudimos conectar con la tienda. Inténtalo de nuevo.';
            error.hidden = false;
        } finally {
            submit.disabled = false;
            submit.textContent = submitLabel;
        }
    });
}

// Carrito: al cambiar el color se ofrecen sus tallas (manteniendo la elegida si existe) y la línea se actualiza sola.
document.querySelectorAll('[data-cart-variant]').forEach((form) => {
    const sizes = JSON.parse(form.dataset.sizes || '{}');
    const color = form.querySelector('[data-cart-color]');
    const size = form.querySelector('[data-cart-size]');
    color.addEventListener('change', () => {
        const options = sizes[color.value] ?? [];
        const keep = options.includes(size.value) ? size.value : options[0];
        size.replaceChildren(...options.map((value) => new Option(`Talla ${value}`, value, false, value === keep)));
        form.requestSubmit();
    });
    size.addEventListener('change', () => form.requestSubmit());
});
