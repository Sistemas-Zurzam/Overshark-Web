// Ofertas del piloto (App\Support\PilotOffers): en la oferta con color y talla elegibles, la talla solo ofrece las del
// color elegido; y la oferta al salir se abre una vez por visita cuando la clienta se va (desktop: el mouse sale por
// arriba de la ventana; móvil: cambia de pestaña o app y vuelve). En la campaña, solo con la flecha o «atrás».
document.querySelectorAll('[data-offer-form]').forEach((form) => {
    const color = form.querySelector('[data-offer-color]');
    const size = form.querySelector('[data-offer-size]');

    if (!color || !size) {
        return;
    }

    let variants = {};
    let images = {};

    try {
        variants = JSON.parse(form.dataset.variants || '{}');
        images = JSON.parse(form.dataset.images || '{}');
    } catch {
        return;
    }

    const photo = form.querySelector('[data-offer-photo]');

    color.addEventListener('change', () => {
        size.replaceChildren(...(variants[color.value] || []).map((value) => new Option(value, value)));
        // La foto sigue al color elegido.
        if (photo && images[color.value]) {
            photo.src = images[color.value];
        }
    });
});

const exitOffer = document.querySelector('[data-exit-offer]');
// Campaña: «atrás» del navegador muestra la oferta de salida en la landing; nunca lleva a la tienda (ver abajo).
const campaignLeave = document.querySelector('[data-campaign-back]')?.dataset.campaignBack || null;
const EXIT_KEY = 'osExitOfferShown';

const openExitOffer = () => {
    // Una vez por visita, y nunca encima del modal de "Te puede interesar" ni del carrito abierto.
    // En el carrito de la campaña no hay oferta de salida: «atrás» vuelve al combo (data-campaign-offer="0").
    if (!exitOffer || document.querySelector('[data-campaign-offer="0"]') || sessionStorage.getItem(EXIT_KEY) || document.querySelector('[data-suggest-modal]') || !exitOffer.hidden) {
        return false;
    }

    sessionStorage.setItem(EXIT_KEY, '1');
    exitOffer.hidden = false;
    exitOffer.querySelector('button, select')?.focus();

    return true;
};

const closeExitOffer = () => {
    if (exitOffer) {
        exitOffer.hidden = true;
    }
};

if (exitOffer) {
    exitOffer.querySelectorAll('[data-exit-close]').forEach((element) => element.addEventListener('click', closeExitOffer));
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && !exitOffer.hidden) {
            closeExitOffer();
        }
    });
}

// En la campaña la oferta sale solo con la flecha de la cabecera o «atrás» del navegador (más abajo): ni al llevar el
// mouse hacia las pestañas ni al volver de otra app, porque interrumpía a la clienta mientras elegía sus prendas.
if (exitOffer && !campaignLeave) {
    // Desktop: el mouse sale por el borde superior (hacia las pestañas o el botón de cerrar).
    document.addEventListener('mouseout', (event) => {
        if (!event.relatedTarget && event.clientY <= 0) {
            openExitOffer();
        }
    });

    // Móvil: se fue a otra app o pestaña un momento y volvió.
    let hiddenAt = 0;
    document.addEventListener('visibilitychange', () => {
        if (document.visibilityState === 'hidden') {
            hiddenAt = Date.now();
        } else if (hiddenAt && Date.now() - hiddenAt > 3000 && matchMedia('(pointer: coarse)').matches) {
            openExitOffer();
        }
    });
}

if (campaignLeave) {
    // Flecha de la cabecera (landing): la primera vez abre la oferta de salida; ya vista, retrocede como «atrás».
    document.querySelectorAll('[data-campaign-leave]').forEach((link) => {
        link.addEventListener('click', (event) => {
            event.preventDefault();
            if (!openExitOffer()) {
                history.back();
            }
        });
    });

    // Botón «atrás» del navegador: se deja una entrada extra en el historial. En la landing, la primera vez abre la oferta
    // y después retrocede de verdad (a donde vino: el anuncio); en las demás páginas vuelve a la landing. Nunca a la tienda.
    history.pushState({ osExitGuard: true }, '');
    window.addEventListener('popstate', () => {
        if (openExitOffer()) {
            history.pushState({ osExitGuard: true }, '');
            return;
        }
        if (campaignLeave === 'back') {
            history.back();
            return;
        }
        window.location.href = campaignLeave;
    });
} else if (exitOffer) {
    // Botón «atrás» del navegador: se deja una entrada extra en el historial; al volver a ella se abre la oferta.
    history.pushState({ osExitGuard: true }, '');
    window.addEventListener('popstate', () => {
        // Primera vez: la oferta y se deja otra entrada. Ya vista: se retrocede de verdad (sin trampa).
        if (openExitOffer()) {
            history.pushState({ osExitGuard: true }, '');
        } else {
            history.back();
        }
    });
}
