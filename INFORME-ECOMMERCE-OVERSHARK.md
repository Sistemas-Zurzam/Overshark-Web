# Informe del e-commerce Overshark

Tienda en línea multimarca (Overshark, Overshark Girls y Bravos) desarrollada en **Laravel 12 / PHP 8.4**, con Blade, Tailwind 4 y Vite. Incluye tienda pública, proceso de compra, panel de administración, integraciones externas y campañas de venta. Las funciones que dependen de pruebas de este equipo se indican como "verificado en local".

---

## 1. Resumen ejecutivo (versión para CV / portafolio)

- Desarrollé de punta a punta un e-commerce multimarca en Laravel 12 para venta de prendas, con tienda pública, carrito, checkout, panel administrativo y trazabilidad de pedidos. Cubre tres marcas con identidad visual propia (Overshark, Overshark Girls y Bravos).
- Implementé el proceso de compra completo (carrito → datos → pago → confirmación → página de gracias). Incluye cálculo de precios con combos, escalones por monto, ofertas cruzadas y ofertas de campaña, envío por zona y pago con Yape, Plin, tarjeta o contraentrega.
- Integré la tienda con sistemas externos: inventario y productos desde ZAZU, CRM, correo transaccional y WhatsApp. Los avisos de pedido salen por correo y, si la clienta no dejó correo, por WhatsApp.
- Configuré el seguimiento de ventas con píxeles de Meta y TikTok por marca, más eventos desde el servidor (Meta Conversions API y TikTok Events API) y un catálogo XML para Meta.
- Diseñé un sistema de ofertas dinámicas para aumentar el ticket promedio y liquidar prendas de baja rotación. Hay ofertas al agregar, antes de pagar y al salir del sitio, todas configurables desde el panel.
- Construí enlaces de campaña (`/c/{slug}`) con landing propia, carrito aparte, oferta de salida en hoja inferior y regalo con temporizador de 5 minutos.
- Mantuve una suite de **429 pruebas automatizadas** (57 archivos de pruebas de funcionalidad) y endurecí la seguridad, con CSRF, validaciones, sanitización de CSV y control de acceso por roles.

---

## 2. Arquitectura y stack

| Capa | Tecnología |
|---|---|
| Backend | Laravel 12, PHP 8.4 |
| Vistas | Blade, Tailwind 4 (utilidades en `@layer`), CSS propio por marca |
| Frontend | JavaScript modular con Vite (carrito, armador de combos, ofertas, campañas) |
| Base de datos | SQLite en desarrollo (56 migraciones) |
| Pruebas | PHPUnit 11 (429 pruebas) |
| Integraciones | ZAZU (inventario), CRM, correo, WhatsApp, Meta, TikTok |

Organización del código:
- `app/Support/`: lógica de negocio reutilizable. Precios (`CartPricing`), carrito en sesión (`SessionCart`), checkout (`Checkout`), ofertas (`PilotOffers`, `CheckoutOffers`, `PackOffers`, `CampaignRemate`), envíos (`Shipping`, `DeliveryCoverage`), seguimiento (`PixelEvents`) e integraciones (`Integrations`).
- `app/Http/Controllers/Admin/`: 25 controladores del panel.
- `app/Models/`: 11 modelos principales y 25 en el módulo administrativo.
- `routes/web.php`: rutas de tienda, checkout y campañas.

---

## 3. Tienda pública

- **Portadas por marca** con banners administrables. Overshark, Girls y Bravos tienen cada una su portada, menú, colores y footer.
- **Catálogo y búsqueda** con categorías, fotos por color (galería por producto y color), tarjetas de producto, búsqueda por texto y miniaturas optimizadas.
- **Ficha de producto** con selección de color y talla, stock real por variante y URL amigable (`id-slug`).
- **Combos**: página de combo con una tarjeta por prenda, color y talla por unidad, avance guardado en el equipo y precio de combo aplicado automáticamente.
- **Armadores de outfits** (Bravos y Overshark): constructor de looks con prendas combinables.
- **Versión móvil** con navegación, tarjetas y páginas propias.
- **Páginas de contenido** (Nosotros, FAQ, Contacto, legales), administrables desde el panel.
- **Libro de Reclamaciones** con formulario y gestión desde el administrador.
- **SEO**: `robots`, sitemap, páginas de campaña con `noindex`.

---

## 4. Carrito y motor de precios

El carrito vive en sesión. `CartPricing` calcula el total en pasos ordenados:

1. Precio base por unidad.
2. Combos (se aplican solos con el mejor precio).
3. Promociones y ofertas cruzadas.
4. Ofertas especiales (regalo o descuento) mientras el carrito lleve la prenda que las activa.
5. Escalón por monto: porcentaje o monto fijo según lo comprado.
6. Envío según zona.

Además:
- Sugerencias "Te puede interesar" al agregar, administrables (`CartSuggestions`).
- Aviso de oferta aplicada y ahorro en el carrito.
- Control de stock por variante en todo el proceso.

---

## 5. Checkout y pedidos

- **Flujo**: Carrito → Datos → Pago → Confirmado, con pantalla de estado y página de gracias (`/checkout/pedido/{numero}/gracias`) donde se dispara el evento de compra.
- **Datos del cliente**: documento (DNI u otro), dirección con departamento, provincia y distrito, tipo de envío y cobertura de entrega.
- **Pago**: Yape, Plin, tarjeta (pasarelas configurables) y contraentrega, con comprobante de pago.
- **Token por intento de compra**: evita pedidos duplicados si se envía dos veces el formulario.
- **Cuenta de cliente**: direcciones guardadas y compra con sus datos.
- **Tareas por pedido** (`OrderFulfillment`): CRM de venta, correo de confirmación y WhatsApp. Cada una con estado y reintento.
- **Notificación al cliente**: confirmación por correo y, si no dejó correo, por WhatsApp.

---

## 6. Sistema de ofertas dinámicas

Configurable desde el panel (**Ofertas del checkout**), sin tocar código:

| Momento | Qué ocurre |
|---|---|
| Al agregar | Regalo o descuento con color y talla elegidos por el sistema (talla y color con más stock o menor rotación) |
| Antes de pagar | La clienta elige solo la talla, con descuento |
| Al salir del sitio | Oferta de última oportunidad (mouse que sale, volver a la pestaña, botón atrás) |

- **Disparadores**: una prenda (p. ej. Waffle) o un combo completo.
- **Remate de packs** (`PackOffers`): unidades repartidas entre colores según el stock libre.
- **Rotación**: el color con menos ventas en 60 días se ofrece primero (cálculo guardado una hora para no recorrer los pedidos en cada visita).
- Una sola oferta de salida por visita, sin "trampa" en el botón atrás.

---

## 7. Enlaces de campaña (`/c/{slug}`)

- Landing sin menú ni pie, con UTM intactos, contador de clics y `noindex`.
- **Diseño DEMO4.0** en móvil: foto del color, precio, 5 prendas, tarjeta de color y talla, cajas de confianza y barra de compra fija. Las 13 fotos de color están en webp.
- **Carrito propio de la campaña**: el de la tienda se guarda y vuelve al salir.
- **Remate** de prendas extra a precio especial en la página de datos.
- **Oferta de salida** como hoja inferior ("6 prendas por el mismo precio").
- **Regalo con temporizador de 5 minutos**: reloj en la cabecera con estados (verde, amarillo, rojo con pulso). Si vence antes del pago, el regalo sale del carrito; al llegar al pago queda asegurado.
- Administración desde **Admin → Campañas**.

---

## 8. Panel de administración

Gestión de: productos y variantes, fotos por color, categorías, combos, promociones, escalones de carrito, sugerencias, banners, portadas por marca, páginas de contenido, métodos de pago, pasarelas, mensajería de contacto, Libro de Reclamaciones, clientes, couriers y pedidos. Incluye:

- Usuarios con **roles y permisos**, y recuperación de contraseña.
- **Ventas por marca** (`BrandSales`).
- Seguimiento de pedidos con tareas y estados.
- Configuración de **integraciones** y claves de API / webhooks.
- Ofertas de checkout y enlaces de campaña.

---

## 9. Integraciones y analítica

- **ZAZU**: sincronización de productos y stock (inventario por variante).
- **CRM**: registro de la venta como tarea del pedido.
- **Correo transaccional** y **WhatsApp** (plantillas, solo cuando no hay correo). Se estimó el costo para 1 000 pedidos diarios según el canal.
- **Píxeles por marca** (Meta y TikTok) con prefijos `girls_` y `bravos_`; si falta el de una marca, se usa el de Overshark.
- **Eventos desde el servidor**: Meta Conversions API y TikTok Events API con ejecución diferida (`defer()`).
- **Catálogo para Meta**: feed XML `/feeds/meta/{token}.xml`.
- Eventos estándar: ver producto, agregar al carrito, iniciar checkout y compra.

---

## 10. Calidad y seguridad

- **429 pruebas automatizadas**, con 3 fallos conocidos de entorno:
  - Una prueba de Bravos (`BrandManagementTest`).
  - Una prueba que necesita el servicio Zazu local (`IntegrationsTest`).
  - Una que comprueba que Livewire no esté instalado (`SecurityHardeningTest`).
- Endurecimiento: CSRF, validación de formularios, sanitización de CSV, control de acceso por rol, rutas de administración protegidas.
- Respaldo antes de cada migración en la base local.

---

## 11. Cobertura frente a una estrategia de ventas

Cubierto:
- Venta con combos y precios por escalón.
- Oferta al agregar, antes de pagar y al salir.
- Landing de campaña con carrito aparte y regalo con temporizador.
- Medición por marca (píxeles y eventos desde el servidor).
- Confirmación por correo o WhatsApp.

Pendiente o por validar:
- Probar con datos reales (fotos y stock de producción) y no con fotos de marcador.
- Probar el vencimiento real de los 5 minutos en navegador (hoy solo por pruebas automáticas).
- Bloquear el color del regalo en la página del carrito (hoy se puede cambiar).
- Corregir los 3 fallos conocidos de la suite.
- Medir resultados (conversión de las ofertas, ticket promedio) antes de extenderlas a otros productos.

---

## 12. Puntos de CV listos para copiar

- Desarrollé un e-commerce multimarca en Laravel 12 con tienda pública, checkout, panel administrativo y 56 migraciones de base de datos, cubriendo catálogo, combos, pedidos, pagos y logística.
- Implementé un motor de precios con combos, escalones por monto y ofertas dinámicas (al agregar, antes de pagar y al salir), configurable desde el panel por el equipo comercial.
- Integré inventario (ZAZU), CRM, correo y WhatsApp, con notificación de pedidos por canal según los datos de la clienta.
- Configuré analítica de conversión con píxeles de Meta y TikTok por marca, eventos desde el servidor y catálogo XML para anuncios.
- Construí landings de campaña con carrito aislado, oferta de salida y regalo con temporizador, a partir de un prototipo de diseño móvil.
- Aseguré la calidad con 429 pruebas automatizadas y buenas prácticas de seguridad (CSRF, roles, validación y sanitización).
