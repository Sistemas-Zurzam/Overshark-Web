// Ofertas del piloto (App\Support\PilotOffers): en la oferta con color y talla elegibles, la talla solo ofrece las del
// color elegido; y la oferta al salir se abre una vez por visita cuando la clienta se va (desktop: el mouse sale por
// arriba de la ventana; móvil: cambia de pestaña o app y vuelve).
document.querySelectorAll('[data-offer-form]').forEach((form) => {
    const color = form.querySelector('[data-offer-color]');
    const size = form.querySelector('[data-offer-size]');

    if (!color || !size) {
        return;
    }

    let variants = {};

    try {
        variants = JSON.parse(form.dataset.variants || '{}');
    } catch {
        return;
    }

    color.addEventListener('change', () => {
        size.replaceChildren(...(variants[color.value] || []).map((value) => new Option(value, value)));
    });
});

const exitOffer = document.querySelector('[data-exit-offer]');

if (exitOffer) {
    const KEY = 'osExitOfferShown';
    const open = () => {
        // Una vez por visita, y nunca encima del modal de "Te puede interesar" ni del carrito abierto.
        if (sessionStorage.getItem(KEY) || document.querySelector('[data-suggest-modal]') || !exitOffer.hidden) {
            return;
        }

        sessionStorage.setItem(KEY, '1');
        exitOffer.hidden = false;
        exitOffer.querySelector('button, select')?.focus();
    };
    const close = () => {
        exitOffer.hidden = true;
    };

    exitOffer.querySelectorAll('[data-exit-close]').forEach((element) => element.addEventListener('click', close));
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && !exitOffer.hidden) {
            close();
        }
    });

    // Desktop: el mouse sale por el borde superior (hacia las pestañas o el botón de cerrar).
    document.addEventListener('mouseout', (event) => {
        if (!event.relatedTarget && event.clientY <= 0) {
            open();
        }
    });

    // Móvil: se fue a otra app o pestaña un momento y volvió.
    let hiddenAt = 0;
    document.addEventListener('visibilitychange', () => {
        if (document.visibilityState === 'hidden') {
            hiddenAt = Date.now();
        } else if (hiddenAt && Date.now() - hiddenAt > 3000 && matchMedia('(pointer: coarse)').matches) {
            open();
        }
    });
}
