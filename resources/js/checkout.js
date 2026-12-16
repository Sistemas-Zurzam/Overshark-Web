// Checkout (web/checkout/details.blade.php y payment.blade.php).
// Datos y entrega: departamento → provincia → distrito, domicilio solo en Lima, agencias por distrito,
// recojo en almacén (sin dirección ni envío) y factura.
// Pago: despliega el panel del medio elegido, sube la captura (reducida en el navegador), exige aceptar los
// términos y evita el doble envío.
import { productTitle } from './product-name';
import { submitOnce } from './submit-once';
import deliveryCoverage from '../data/delivery-coverage.json';

const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]);
const title = productTitle;
// Los nombres del ubigeo vienen sin tildes: solo se corrige lo que se muestra (el valor que se envía no cambia).
const ACCENTED = {
    ANCASH: 'Áncash', APURIMAC: 'Apurímac', HUANUCO: 'Huánuco', JUNIN: 'Junín', 'SAN MARTIN': 'San Martín',
};
const label = (name) => ACCENTED[String(name).trim().toUpperCase()] ?? title(name);

const options = (items, placeholder, selected) => `<option value="">${placeholder}</option>${items
    .map((item) => `<option value="${item.id}"${String(item.id) === String(selected) ? ' selected' : ''}>${esc(label(item.name))}</option>`).join('')}`;

const details = document.querySelector('[data-checkout-details]');

if (details) {
    const ubigeo = JSON.parse(details.dataset.ubigeo || '[]');
    const $ = (sel) => details.querySelector(sel);
    const departamento = $('[data-ck-departamento]');
    const provincia = $('[data-ck-provincia]');
    const distrito = $('[data-ck-distrito]');
    const agency = $('[data-ck-agency]');
    const homeRadio = details.querySelector('input[name="delivery"][value="domicilio"]');
    const agencyRadio = details.querySelector('input[name="delivery"][value="agencia"]');
    const pickupRadio = details.querySelector('input[name="delivery"][value="almacen"]');
    const summary = document.querySelector('[data-ck-summary]');
    const coveragePanel = $('[data-delivery-coverage]');
    const coverageMapElement = $('[data-delivery-map]');
    const coverageStatus = $('[data-delivery-coverage-status]');
    const locateButton = $('[data-delivery-locate]');
    const addressSearchButton = $('[data-delivery-address-search]');
    const switchAgencyButton = $('[data-delivery-switch-agency]');
    const switchHint = $('[data-delivery-switch-hint]');
    const deliveryLat = $('[data-delivery-lat]');
    const deliveryLng = $('[data-delivery-lng]');
    const addressInput = details.querySelector('input[name="address"]');
    const addressFields = $('[data-ck-address-fields]');
    const googleMapsKey = details.dataset.googleMapsKey;
    const money = (n) => `S/ ${n.toFixed(2)}`;
    let coverageMap = null;
    let coverageMarker = null;
    let googleMapsPromise = null;
    let coverageMapPromise = null;

    const googleRing = (ring) => ring.map(([lng, lat]) => ({ lat, lng }));
    const loadGoogleMaps = () => {
        if (window.google?.maps) return Promise.resolve();
        if (!googleMapsKey) return Promise.reject(new Error('Google Maps no está configurado.'));
        if (googleMapsPromise) return googleMapsPromise;

        googleMapsPromise = new Promise((resolve, reject) => {
            window.__oversharkGoogleMapsReady = resolve;
            const script = document.createElement('script');
            script.src = `https://maps.googleapis.com/maps/api/js?key=${encodeURIComponent(googleMapsKey)}&callback=__oversharkGoogleMapsReady&loading=async&v=weekly`;
            script.async = true;
            script.onerror = () => reject(new Error('No se pudo cargar Google Maps.'));
            document.head.appendChild(script);
        });
        return googleMapsPromise;
    };
    const pointInRing = (lat, lng, ring) => {
        let inside = false;
        for (let i = 0, j = ring.length - 1; i < ring.length; j = i++) {
            const [xi, yi] = ring[i];
            const [xj, yj] = ring[j];
            const cross = (lng - xi) * (yj - yi) - (lat - yi) * (xj - xi);
            if (Math.abs(cross) <= 1e-8
                && lng >= Math.min(xi, xj) - 1e-8 && lng <= Math.max(xi, xj) + 1e-8
                && lat >= Math.min(yi, yj) - 1e-8 && lat <= Math.max(yi, yj) + 1e-8) return true;
            if (((yi > lat) !== (yj > lat)) && (lng < ((xj - xi) * (lat - yi)) / ((yj - yi) || Number.EPSILON) + xi)) inside = !inside;
        }
        return inside;
    };
    const isCovered = (lat, lng) => {
        const { coverage, exclusions = [] } = deliveryCoverage;
        if (!pointInRing(lat, lng, coverage.outer)) return false;
        if ((coverage.holes || []).some((hole) => pointInRing(lat, lng, hole))) return false;
        return !exclusions.some((polygon) => pointInRing(lat, lng, polygon));
    };
    // offerAgency: muestra «Enviar por courier». outside: además el aviso de fuera de cobertura junto a la dirección.
    const setCoverageStatus = (message, covered = null, offerAgency = false, outside = false) => {
        coverageStatus.textContent = message;
        coverageStatus.classList.toggle('text-[#147d5b]', covered === true);
        coverageStatus.classList.toggle('text-[#a3261c]', covered === false);
        coverageStatus.classList.toggle('text-[#65717c]', covered === null);
        switchAgencyButton.hidden = !offerAgency;
        switchHint.classList.toggle('hidden', !outside);
    };
    // Delivery solo dentro de la cobertura: fuera de ella se avisa y se ofrece el envío por courier (agencia Shalom).
    const OUTSIDE = 'El punto está fuera del área verde de delivery.';
    const setDeliveryPoint = (latlng) => {
        const lat = Number(latlng.lat.toFixed(7));
        const lng = Number(latlng.lng.toFixed(7));
        deliveryLat.value = lat;
        deliveryLng.value = lng;
        coverageMarker.setPosition({ lat, lng });
        const covered = isCovered(lat, lng);
        setCoverageStatus(covered ? 'Dirección ubicada dentro de la cobertura de delivery.' : OUTSIDE, covered, !covered, !covered);
        return covered;
    };
    const clearDeliveryPoint = () => {
        deliveryLat.value = '';
        deliveryLng.value = '';
        setCoverageStatus('Ubica tu dirección: toca el punto en el mapa o búscala con el botón de arriba. Si no, al continuar la buscamos por ti.');
    };
    const initCoverageMap = () => {
        if (coverageMap || !coverageMapElement) return Promise.resolve();
        if (coverageMapPromise) return coverageMapPromise;
        coverageMapPromise = (async () => {
          try {
            await loadGoogleMaps();
            const { coverage, exclusions = [] } = deliveryCoverage;
            coverageMap = new window.google.maps.Map(coverageMapElement, {
                center: { lat: -12.04, lng: -77.03 },
                zoom: 11,
                mapTypeControl: false,
                streetViewControl: false,
                fullscreenControl: false,
            });
            const boundary = new window.google.maps.Polygon({
                paths: googleRing(coverage.outer),
                strokeColor: '#147d5b', strokeOpacity: 0.95, strokeWeight: 2,
                fillColor: '#27ae7c', fillOpacity: 0.16, map: coverageMap,
            });
            [...(coverage.holes || []), ...exclusions].forEach((polygon) => new window.google.maps.Polygon({
                paths: googleRing(polygon),
                strokeColor: '#a3261c', strokeOpacity: 0.95, strokeWeight: 1.5,
                fillColor: '#dc4138', fillOpacity: 0.38, map: coverageMap,
            }));

            const bounds = new window.google.maps.LatLngBounds();
            coverage.outer.forEach(([lng, lat]) => bounds.extend({ lat, lng }));
            coverageMap.fitBounds(bounds);

            const savedLat = Number(deliveryLat.value);
            const savedLng = Number(deliveryLng.value);
            const hasSavedPoint = deliveryLat.value !== '' && deliveryLng.value !== '' && Number.isFinite(savedLat) && Number.isFinite(savedLng);
            const initial = hasSavedPoint ? { lat: savedLat, lng: savedLng } : { lat: -12.04, lng: -77.03 };
            coverageMarker = new window.google.maps.Marker({ position: initial, draggable: true, map: coverageMap });
            coverageMap.addListener('click', (event) => setDeliveryPoint(event.latLng.toJSON()));
            coverageMarker.addListener('dragend', () => setDeliveryPoint(coverageMarker.getPosition().toJSON()));
            if (hasSavedPoint) setDeliveryPoint(initial);
        } catch (error) {
            coverageMapElement.innerHTML = '<div class="flex h-full items-center justify-center bg-[#f3f6f8] px-6 text-center text-sm text-[#65717c]">Configura GOOGLE_MAPS_API_KEY para mostrar Google Maps.</div>';
            setCoverageStatus(error.message || 'No se pudo mostrar el mapa de Google.', false);
          }
        })();
        return coverageMapPromise;
    };

    // Busca la dirección escrita y pone el punto. Devuelve 'covered', 'outside', 'notfound' o 'error'.
    const searchDeliveryAddress = async () => {
        const address = addressInput.value.trim();
        if (!address) {
            setCoverageStatus('Escribe tu dirección exacta antes de buscarla.', false);
            addressInput.focus();
            return 'notfound';
        }

        const department = currentDepartment();
        const province = currentProvince();
        const district = province?.distritos.find((item) => String(item.id) === distrito.value);
        const query = [address, district?.name, province?.name, department?.name, 'Perú'].filter(Boolean).join(', ');
        addressSearchButton.disabled = true;
        setCoverageStatus('Buscando la dirección en Google Maps…');

        try {
            await initCoverageMap();
            if (!coverageMap) return 'error';

            const { Geocoder } = await window.google.maps.importLibrary('geocoding');
            const geocoder = new Geocoder();
            const { results = [] } = await geocoder.geocode({
                address: query,
                componentRestrictions: { country: 'PE' },
                region: 'PE',
            });
            if (!results.length) {
                setCoverageStatus('No encontramos esa dirección en el mapa. Toca el punto exacto en el mapa o elige envío por courier (agencia Shalom).', false, true);
                return 'notfound';
            }

            const point = results[0].geometry.location.toJSON();
            coverageMap.setCenter(point);
            coverageMap.setZoom(16);
            return setDeliveryPoint(point) ? 'covered' : 'outside';
        } catch (error) {
            console.error('No se pudo buscar la dirección de delivery:', error);
            setCoverageStatus('No pudimos ubicar tu dirección. Toca el punto exacto en el mapa o elige envío por courier (agencia Shalom).', false, true);
            return 'error';
        } finally {
            addressSearchButton.disabled = false;
        }
    };

    addressSearchButton.addEventListener('click', searchDeliveryAddress);
    addressInput.addEventListener('keydown', (event) => {
        if (event.key === 'Enter' && homeRadio.checked) {
            event.preventDefault();
            searchDeliveryAddress();
        }
    });
    switchAgencyButton.addEventListener('click', () => {
        agencyRadio.checked = true;
        agencyRadio.dispatchEvent(new Event('change', { bubbles: true }));
        $('[data-ck-agency-field]').scrollIntoView({ behavior: 'smooth', block: 'center' });
    });

    // Con el punto de la ubicación, Google dice departamento, provincia, distrito y calle: se llenan los campos.
    const fillAddressFromPoint = async (point) => {
        const { Geocoder } = await window.google.maps.importLibrary('geocoding');
        const { results = [] } = await new Geocoder().geocode({ location: point, region: 'PE' });
        const parts = results[0]?.address_components ?? [];
        if (!parts.length) return;
        // Nombres de cada tipo en todos los resultados, en el orden de tipos pedido (no en el orden en que vienen):
        // en Lima, «locality» suele ser «Lima» y el distrito real viene como «administrative_area_level_3» o «sublocality».
        const names = (...types) => types.flatMap((type) => results.flatMap((result) => (result.address_components ?? [])
            .filter((c) => c.types.includes(type)).map((c) => c.long_name)));
        const pick = (...types) => names(...types)[0] ?? '';
        const norm = (text) => String(text).normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase()
            .replace(/^(provincia|departamento|distrito|municipalidad (metropolitana|provincial|distrital)) de /, '').trim();
        // Primero un nombre idéntico en cualquiera de los candidatos; solo si no hay, uno que lo contenga.
        const match = (list, candidates) => {
            const wanted = candidates.filter(Boolean).map(norm);
            for (const name of wanted) {
                const exact = list.find((item) => norm(item.name) === name);
                if (exact) return exact;
            }
            for (const name of wanted) {
                const near = list.find((item) => name.includes(norm(item.name)) || norm(item.name).includes(name));
                if (near) return near;
            }
            return null;
        };

        const dep = match(ubigeo, names('administrative_area_level_1'));
        if (dep) {
            departamento.value = String(dep.id);
            fillProvinces();
            const prov = match(dep.provincias, names('administrative_area_level_2', 'locality'));
            if (prov) {
                provincia.value = String(prov.id);
                fillDistricts();
                // El distrito más específico primero; «Lima» (locality) solo si no hay otro (Cercado de Lima).
                const dist = match(prov.distritos, names('administrative_area_level_3', 'sublocality_level_1', 'sublocality', 'neighborhood', 'locality'));
                if (dist) distrito.value = String(dist.id);
            }
        }

        const street = [pick('route'), pick('street_number')].filter(Boolean).join(' ');
        if (street && !addressInput.value.trim()) addressInput.value = street;

        // Sin disparar «change» en departamento ni provincia: eso volvía a llenar las listas y borraba lo elegido (el
        // distrito quedaba desactivado y no se enviaba: «Elige tu distrito»). Se actualiza lo que depende de ellos aquí.
        // «change» (no «input»): escribir en la dirección borra el punto del mapa, y aquí el punto es el de la ubicación.
        syncDelivery();
        [distrito, addressInput].forEach((field) => field.dispatchEvent(new Event('change', { bubbles: true })));
        setCoverageStatus('Revisa que tu distrito y dirección estén bien.');
    };

    locateButton.addEventListener('click', () => {
        if (!navigator.geolocation) {
            setCoverageStatus('Tu navegador no permite detectar la ubicación. Marca el punto en el mapa.', false);
            return;
        }
        locateButton.disabled = true;
        setCoverageStatus('Buscando tu ubicación…');
        navigator.geolocation.getCurrentPosition((position) => {
            const point = { lat: position.coords.latitude, lng: position.coords.longitude };
            initCoverageMap().then(() => {
                if (coverageMap) {
                    coverageMap.setCenter(point);
                    coverageMap.setZoom(16);
                    setDeliveryPoint(point);
                }
                fillAddressFromPoint(point).catch(() => {});
                locateButton.disabled = false;
            });
        }, () => {
            setCoverageStatus('No pudimos acceder a tu ubicación. Marca el punto en el mapa.', false);
            locateButton.disabled = false;
        }, { enableHighAccuracy: true, timeout: 10000, maximumAge: 60000 });
    });

    const currentDepartment = () => ubigeo.find((d) => String(d.id) === departamento.value);
    const currentProvince = () => currentDepartment()?.provincias.find((p) => String(p.id) === provincia.value);

    // Con el distrito guardado, se reconstruyen departamento y provincia.
    const saved = Number(details.dataset.distrito || 0);
    let savedDep = '';
    let savedProv = '';
    ubigeo.forEach((d) => d.provincias.forEach((p) => {
        if (p.distritos.some((x) => x.id === saved)) {
            savedDep = d.id;
            savedProv = p.id;
        }
    }));

    departamento.innerHTML = options(ubigeo, 'Elige', savedDep);

    const fillProvinces = (selected = '') => {
        const dep = currentDepartment();
        provincia.innerHTML = options(dep?.provincias ?? [], 'Elige', selected);
        provincia.disabled = !dep;
    };
    const fillDistricts = (selected = '') => {
        const prov = currentProvince();
        distrito.innerHTML = options(prov?.distritos ?? [], 'Selecciona tu distrito', selected);
        distrito.disabled = !prov;
    };

    // Agencias Shalom de la provincia elegida, primero las del distrito (web.checkout.courier-agencies).
    // El buscador filtra por distrito, avenida o nombre; debajo se muestra la dirección de la elegida.
    const agencySearch = $('[data-ck-agency-search]');
    const agencyDetail = $('[data-ck-agency-detail]');
    const agencyOptions = $('[data-ck-agency-options]');
    let agencyRequest = 0;
    let agencyList = [];

    const showAgencyDetail = () => {
        const chosen = agencyList.find((a) => String(a.id) === agency.value);
        agencyDetail.textContent = chosen ? `Dirección: ${chosen.address}` : '';
        if (agency.value) agency.dataset.selected = agency.value;
        agencyOptions?.querySelectorAll('[data-ck-agency-option]').forEach((option) => {
            option.setAttribute('aria-checked', String(option.dataset.ckAgencyOption === agency.value));
        });
    };

    const agencyOption = (a) => `<option value="${a.id}"${String(a.id) === agency.dataset.selected ? ' selected' : ''}>${esc(title(a.name))}${a.zone ? ` · ${esc(title(a.zone))}` : ''}</option>`;
    const renderAgencyCards = (agencies) => {
        if (!agencyOptions) return;
        const selected = agencies.find((a) => String(a.id) === agency.dataset.selected);
        const firstThree = agencies.slice(0, 3);
        const suggested = selected && !firstThree.some((a) => a.id === selected.id)
            ? [selected, ...agencies.filter((a) => a.id !== selected.id).slice(0, 2)]
            : firstThree;
        agencyOptions.innerHTML = suggested.length
            ? suggested.map((a) => `<button type="button" class="ckf-agency-option" role="radio" aria-checked="false" data-ck-agency-option="${a.id}"><span class="ckf-agency-dot" aria-hidden="true"></span><span><b>${esc(title(a.name))}</b><small>${esc(title(a.address))}</small></span></button>`).join('')
            : `<p class="ckf-note">${agencySearch.value.trim() ? 'Ninguna agencia coincide con tu búsqueda.' : 'No hay agencias Shalom en tu zona.'}</p>`;
    };

    const loadAgencies = async () => {
        const dep = currentDepartment();
        const prov = currentProvince();
        const dist = prov?.distritos.find((x) => String(x.id) === distrito.value);
        if (!dist) {
            agency.innerHTML = '<option value="">Elige primero tu distrito</option>';
            agencyDetail.textContent = '';
            if (agencyOptions) agencyOptions.innerHTML = '';
            return;
        }
        const request = ++agencyRequest;
        if (agencyOptions) agencyOptions.innerHTML = '<p class="ckf-note">Buscando agencias Shalom…</p>';
        agency.innerHTML = '<option value="">Buscando agencias Shalom…</option>';
        const params = new URLSearchParams({ departamento: dep.name, provincia: prov.name, distrito: dist.name, q: agencySearch.value.trim() });
        try {
            const response = await fetch(`${details.dataset.agenciesUrl}?${params}`, { headers: { Accept: 'application/json' } });
            const { agencies = [] } = await response.json();
            if (request !== agencyRequest) return;
            agencyList = agencies;
            const near = agencies.filter((a) => a.near);
            const others = agencies.filter((a) => !a.near);
            agency.innerHTML = agencies.length
                ? `<option value="">Elige una agencia Shalom (${agencies.length})</option>${near.length ? `<optgroup label="En ${esc(title(dist.name))}">${near.map(agencyOption).join('')}</optgroup>` : ''}${others.length ? `<optgroup label="${near.length ? 'Otras agencias cercanas' : `Agencias en ${esc(title(prov.name))}`}">${others.map(agencyOption).join('')}</optgroup>` : ''}`
                : `<option value="">${agencySearch.value.trim() ? 'Ninguna agencia coincide con tu búsqueda.' : 'No hay agencias Shalom en tu zona. Escríbenos por WhatsApp.'}</option>`;
            renderAgencyCards(agencies);
            showAgencyDetail();
        } catch {
            agency.innerHTML = '<option value="">No pudimos cargar las agencias. Intenta de nuevo.</option>';
            if (agencyOptions) agencyOptions.innerHTML = '<p class="ckf-err">No pudimos cargar las agencias. Intenta de nuevo.</p>';
        }
    };

    let searchTimer;
    agencySearch.addEventListener('input', () => {
        clearTimeout(searchTimer);
        searchTimer = setTimeout(loadAgencies, 250);
    });
    agency.addEventListener('change', showAgencyDetail);
    agencyOptions?.addEventListener('click', (event) => {
        const option = event.target.closest('[data-ck-agency-option]');
        if (!option) return;
        agency.value = option.dataset.ckAgencyOption;
        agency.dispatchEvent(new Event('change', { bubbles: true }));
    });

    const syncDelivery = () => {
        homeRadio.disabled = false;
        $('[data-ck-home]').classList.remove('is-disabled');
        $('[data-ck-home-note]').textContent = 'Entrega a domicilio';
        addressSearchButton.classList.toggle('hidden', !homeRadio.checked);
        addressFields.classList.toggle('hidden', agencyRadio.checked);
        addressInput.required = homeRadio.checked;
        $('[data-ck-agency-field]').classList.toggle('hidden', !agencyRadio.checked);
        agency.required = agencyRadio.checked;

        // Recojo en almacén: sin dirección. Envío según la entrega (domicilio, agencia Shalom o almacén gratis).
        $('[data-ck-address]').classList.toggle('hidden', pickupRadio.checked);
        coveragePanel.classList.toggle('hidden', !homeRadio.checked);
        if (homeRadio.checked) {
            initCoverageMap();
        }
        if (summary) {
            const subtotal = Number(summary.dataset.subtotal);
            const costs = JSON.parse(summary.dataset.shippingCosts || '{}');
            const chosen = [homeRadio, agencyRadio, pickupRadio].find((radio) => radio.checked)?.value ?? 'domicilio';
            const shipping = Number(costs[chosen] ?? 0);
            summary.querySelector('[data-ck-shipping]').textContent = shipping > 0 ? money(shipping) : 'Gratis';
            const shippingLabel = summary.querySelector('[data-ck-shipping-label]');
            if (shippingLabel) {
                shippingLabel.textContent = { domicilio: 'Envío Lima', agencia: 'Envío agencia Shalom', almacen: 'Recojo en almacén' }[chosen] ?? 'Envío';
            }
            summary.querySelector('[data-ck-total]').textContent = money(subtotal + shipping);
        }
    };

    fillProvinces(savedProv);
    fillDistricts(saved || '');
    syncDelivery();
    if (agencyRadio.checked) loadAgencies();

    departamento.addEventListener('change', () => { clearDeliveryPoint(); fillProvinces(); fillDistricts(); syncDelivery(); loadAgencies(); });
    provincia.addEventListener('change', () => { clearDeliveryPoint(); fillDistricts(); loadAgencies(); });
    // Corregir el distrito no borra el punto del mapa: el punto es la ubicación exacta (antes obligaba a volver a marcarlo,
    // y «Usar mi ubicación» volvía a poner el distrito equivocado).
    distrito.addEventListener('change', () => { loadAgencies(); });
    addressInput.addEventListener('input', () => {
        if (homeRadio.checked) clearDeliveryPoint();
    });
    [homeRadio, agencyRadio, pickupRadio].forEach((radio) => radio.addEventListener('change', () => {
        syncDelivery();
        if (agencyRadio.checked) loadAgencies();
    }));

    details.querySelectorAll('[data-ck-invoice]').forEach((radio) => radio.addEventListener('change', () => {
        const isInvoice = radio.value === 'factura' && radio.checked;
        $('[data-ck-company]').classList.toggle('hidden', !isInvoice);
        $('[data-ck-ruc]').required = isInvoice;
        $('[data-ck-razon]').required = isInvoice;
    }));

    // Delivery solo con la dirección ubicada dentro de la cobertura (el servidor también lo comprueba). Sin punto, se busca
    // la dirección escrita y, si queda dentro, se continúa solo; fuera o sin encontrarla, se sugiere el courier.
    let locating = false;
    details.addEventListener('submit', async (event) => {
        if (!homeRadio.checked) return;
        const hasPoint = deliveryLat.value !== '' && deliveryLng.value !== '';
        if (hasPoint && isCovered(Number(deliveryLat.value), Number(deliveryLng.value))) return;
        event.preventDefault();
        const blocked = () => coveragePanel.scrollIntoView({ behavior: 'smooth', block: 'center' });
        if (hasPoint) {
            setCoverageStatus(OUTSIDE, false, true, true);
            blocked();
            return;
        }
        if (locating || !addressInput.value.trim()) {
            if (!locating) setCoverageStatus('Escribe tu dirección y ubícala en el mapa.', false);
            blocked();
            return;
        }
        locating = true;
        const result = await searchDeliveryAddress();
        locating = false;
        if (result === 'covered') {
            details.requestSubmit();
        } else {
            blocked();
        }
    });
    // Evita el doble envío y vuelve a habilitar el botón si la clienta regresa con Atrás.
    submitOnce(details);

    // «Guardamos estos datos en tu celular para tu próxima compra»: nombre, celular, documento y correo en este equipo.
    const rememberKey = 'os-checkout-datos';
    const remembered = (() => { try { return JSON.parse(localStorage.getItem(rememberKey) || '{}'); } catch { return {}; } })();
    details.querySelectorAll('[data-remember]').forEach((field) => {
        if (!field.value && remembered[field.name]) {
            field.value = remembered[field.name];
        }
    });
    details.addEventListener('submit', () => {
        const data = {};
        details.querySelectorAll('[data-remember]').forEach((field) => { data[field.name] = field.value; });
        try { localStorage.setItem(rememberKey, JSON.stringify(data)); } catch { /* sin almacenamiento: no se recuerda */ }
    });
}

const payment = document.querySelector('[data-checkout-payment]');

// 08 · Pagar y confirmar: «Pagas ahora» según la opción, métodos ocultos con contraentrega y el botón con el monto y el medio.
if (payment) {
    const submit = payment.querySelector('[data-ck-submit]');
    const terms = payment.querySelector('[data-ck-terms]');
    const nowLabel = payment.querySelector('[data-ck-now]');
    const methodsBox = payment.querySelector('[data-ck-methods]');
    const money = (n) => `S/ ${Number(n).toFixed(2)}`;

    const render = () => {
        const payNow = payment.querySelector('[data-ck-pay-now]:checked');
        const method = payment.querySelector('[data-ck-method]:checked');
        const amount = Number(payNow?.dataset.amount ?? payment.dataset.total);
        const cod = payNow?.value === 'contraentrega';
        nowLabel.textContent = money(amount);
        methodsBox?.classList.toggle('hidden', cod);
        submit.textContent = cod
            ? 'Separar mi pedido'
            : (method?.dataset.action ?? 'Confirmar pedido').replace('{monto}', money(amount));
        submit.disabled = !terms?.checked || (!cod && !method);

        // Campaña: la barra fija de abajo repite el monto y el botón (form="ck-payment").
        const barNow = document.querySelector('[data-ck-bar-now]');
        const barSubmit = document.querySelector('[data-ck-bar-submit]');
        if (barNow) {
            barNow.textContent = nowLabel.textContent;
        }
        if (barSubmit) {
            barSubmit.textContent = submit.textContent;
            barSubmit.disabled = submit.disabled;
        }
    };

    payment.querySelectorAll('[data-ck-pay-now], [data-ck-method]').forEach((radio) => radio.addEventListener('change', render));
    terms?.addEventListener('change', render);
    payment.addEventListener('submit', (event) => {
        // Otro paso frenó el envío (p. ej. la dirección aún se está ubicando en el mapa): el botón queda listo.
        if (event.defaultPrevented) {
            return;
        }
        if (submit.disabled) {
            event.preventDefault();
            return;
        }
        // Evita el doble envío; el servidor además reutiliza el pedido del mismo token.
        submit.disabled = true;
        submit.textContent = 'Procesando pedido…';
        // Si la respuesta tarda o se queda a medias, el botón vuelve a quedar listo (el servidor no duplica el pedido).
        setTimeout(() => render(), 30000);
    });
    // Al volver atrás, el navegador restaura la página con el botón bloqueado: se vuelve a dejar listo.
    window.addEventListener('pageshow', (event) => {
        if (event.persisted) {
            render();
        }
    });
    render();
}

// 09 · Pago con QR: cuenta regresiva de la reserva y «Copiar» el número de la cuenta.
document.querySelectorAll('[data-ck-countdown]').forEach((el) => {
    const ends = new Date(el.dataset.ckCountdown).getTime();
    // Al vencer se recarga una sola vez (si ya venía vencida, no: evita recargar sin fin).
    const wasRunning = ends > Date.now();
    const tick = () => {
        const left = Math.max(0, Math.round((ends - Date.now()) / 1000));
        el.textContent = `${String(Math.floor(left / 60)).padStart(2, '0')}:${String(left % 60).padStart(2, '0')}`;
        if (left === 0) {
            clearInterval(timer);
            if (wasRunning) {
                setTimeout(() => window.location.reload(), 1500);
            }
        }
    };
    const timer = setInterval(tick, 1000);
    tick();
});
document.querySelectorAll('[data-ck-copy]').forEach((button) => button.addEventListener('click', async () => {
    try {
        await navigator.clipboard.writeText(button.dataset.ckCopy);
        button.textContent = 'Copiado ✓';
    } catch {
        button.textContent = button.dataset.ckCopy;
    }
}));
