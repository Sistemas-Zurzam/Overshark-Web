<?php

namespace App\Support;

use App\Models\PageContent;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Storage;

/**
 * Contenido editable de la tienda (Admin → Contenido de la tienda): barra superior y promos, precios de envío y
 * separo, contacto y preguntas frecuentes, datos del proveedor, textos de las portadas y de los documentos legales.
 *
 * Cada valor tiene un texto por defecto (el que antes estaba escrito en las vistas); lo que se edita en el panel va
 * encima y un campo vacío vuelve al valor por defecto. Los textos pueden llevar marcas que se reemplazan con los
 * valores vigentes, para que un precio se escriba en un solo sitio:
 *   {lima} envío a domicilio · {agencia} envío en agencia · {desde} el envío más barato · {separo} separo en agencia
 *   {separo_lima} separo a domicilio · {combo} precio del combo (p. ej. «3 × S/ 50»)
 */
class SiteContent
{
    public const SLUG = 'tienda';

    public const FAQ_SLOTS = 10;

    public const LEGAL_SECTIONS = 8;

    public static function defaults(): array
    {
        return [
            'promos' => [
                'combo' => '3 × S/ 50',
                'anuncio_pago' => 'Pago contraentrega',
                'wafflera_title' => '9 prendas × S/ 99',
                'wafflera_text' => 'Elige color y talla de cada prenda. Llegan juntas en un solo envío.',
                'wafflera_image_only' => false,
            ],
            'envio' => [
                'home' => (float) config('services.storefront.shipping_home', 15),
                'agency' => (float) config('services.storefront.shipping_agency', 14),
                'deposit_home' => (float) config('services.storefront.cod_deposit_home', 15),
                'deposit_agency' => (float) config('services.storefront.cod_deposit_agency', 30),
                // Contraentrega sin adelanto (delivery en Lima): se paga todo al recibir.
                'cod_sin_adelanto' => true,
            ],
            'proveedor' => ['razon_social' => '', 'ruc' => '', 'domicilio' => '', 'canal' => ''],
            'contacto' => [
                'email' => 'atencioncliente@livex-agency.com.pe',
                'horario' => '9am a 6pm L-V',
                'whatsapp' => '',
                'whatsapp_message' => '',
                // Página Contacto: cabecera y formulario.
                'titulo' => 'Contáctanos',
                'intro' => '¿Tienes preguntas sobre tu pedido, las tallas o un cambio? Te ayudamos antes, durante y después de tu compra.',
                'form_titulo' => 'Escríbenos',
                'form_intro' => 'Déjanos los datos de tu consulta y te respondemos por correo o WhatsApp en horario de atención.',
                'enviado' => 'Gracias por escribirnos. Revisaremos tu mensaje y te responderemos lo antes posible en nuestro horario de atención.',
                'faqs' => [
                    ['¿Cuánto cuesta el envío?', 'En Lima el delivery a domicilio cuesta {lima}. A todo el Perú enviamos a la agencia Shalom que elijas por {agencia}. Si recoges en nuestro almacén, el envío es gratis.'],
                    ['¿Cómo funcionan los combos?', 'En la sección Combos eliges el combo, escoges el color y la talla de cada prenda y lo agregas al carrito con su precio especial. También puedes armar un look completo en «¡Arma tu Outfit!».'],
                    ['¿Qué métodos de pago aceptan?', 'Puedes pagar contraentrega o, al finalizar tu compra, con Yape, Plin o transferencia bancaria.'],
                    ['¿Puedo cambiar la talla de una prenda?', 'Escríbenos con tu número de pedido y la talla que necesitas, y te indicamos cómo hacer el cambio.'],
                    ['¿Cómo sé qué talla me queda?', 'Cada producto muestra sus tallas disponibles. Si tienes dudas, escríbenos con tu altura y peso y te recomendamos la talla ideal.'],
                ],
            ],
            'hero' => [
                'hombre' => [
                    'eyebrow' => 'Colección hombre ',
                    'title' => 'Nacido del',
                    'accent' => 'Océano',
                    'copy' => 'Polo clásico de jersey en Denim y camisa Waffle en Vino. Dos texturas para combinar con tus jeans favoritos.',
                    'cta1_text' => 'Ver colección',
                    'cta1_url' => '',
                    'cta2_text' => 'Arma tu combo',
                    'cta2_url' => '',
                    'categories' => 'Polos, Camisas, Jeans',
                ],
                'mujer' => [
                    'eyebrow' => 'Colección mujer',
                    'title' => 'Nacida del arrecife',
                    'accent' => 'Hecha para brillar',
                    'copy' => 'Básicos suaves, luminosos y con actitud para cada día.',
                ],
            ],
            'home' => [
                'qualities' => [
                    ['title' => 'No destiñe', 'text' => 'Mantiene su color lavado tras lavado.'],
                    ['title' => 'No encoge', 'text' => 'Conserva su forma original siempre.'],
                    ['title' => 'No hace bolitas', 'text' => 'Mayor durabilidad en el uso diario.'],
                ],
                'fabrics' => [
                    ['name' => 'Pique', 'text' => 'Textura de nido de abeja, transpirable'],
                    ['name' => 'Waffle', 'text' => 'Relieve en cuadros que mantiene la forma'],
                    ['name' => 'Jersey', 'text' => 'Suave, ligero y con caída natural'],
                ],
                'benefits' => [
                    ['title' => 'Envíos a todo el Perú', 'text' => 'Lima: delivery {lima}. Agencia Shalom {agencia} a todo el Perú. Recojo en almacén gratis.', 'cta' => 'Ver políticas de envío'],
                    ['title' => 'Pago contraentrega', 'text' => 'Paga al recibir o con Yape, Plin y cualquier billetera que lea QR.', 'cta' => 'Ver métodos de pago'],
                    ['title' => 'Atención al cliente', 'text' => 'Te ayudamos antes, durante y después de tu compra.', 'cta' => 'Escríbenos por WhatsApp'],
                ],
            ],
            'legal' => ['note' => LegalDocuments::DRAFT_NOTE, 'hide_note' => false],
        ];
    }

    /** Lo guardado en el panel (sin valores vacíos, que vuelven al texto por defecto). */
    public static function saved(): array
    {
        return PageContent::contentFor(self::SLUG);
    }

    /** Valor de una ruta («envio.home»): lo editado o, si está vacío, el valor por defecto. */
    public static function get(string $path, mixed $default = null): mixed
    {
        $saved = Arr::get(self::saved(), $path);

        if ($saved !== null && $saved !== '' && $saved !== []) {
            return $saved;
        }

        return Arr::get(self::defaults(), $path, $default);
    }

    /** Texto de una ruta con las marcas de precio ya reemplazadas. */
    public static function text(string $path): string
    {
        return self::t((string) self::get($path, ''));
    }

    /** Reemplaza las marcas ({lima}, {agencia}, {desde}, {separo}, {separo_lima}, {combo}) por los valores vigentes. */
    public static function t(string $text): string
    {
        if (! str_contains($text, '{')) {
            return $text;
        }

        return strtr($text, [
            '{lima}' => self::money(Shipping::rate('domicilio')),
            '{agencia}' => self::money(Shipping::rate('agencia')),
            '{desde}' => self::money(Shipping::cheapest()),
            '{separo}' => self::money(Checkout::depositFor('agencia')),
            '{separo_lima}' => self::money(Checkout::depositFor('domicilio')),
            '{combo}' => str_contains($text, '{combo}') ? self::combo() : '',
        ]);
    }

    /**
     * Combo que se anuncia ({combo}, cinta superior): el más conveniente que la marca tiene a la venta; si no tiene
     * ninguno, el texto «Precio del combo» del panel. $brand: Overshark, Girls o Bravos (por defecto, la línea de la sesión).
     */
    public static function combo(?string $brand = null): string
    {
        $brand ??= session('storefront.line') === 'mujer' ? 'Girls' : 'Overshark';

        return ComboCatalog::headline($brand) ?? (string) self::get('promos.combo');
    }

    /** «S/ 15» (sin decimales si es entero) o «S/ 15.50». */
    public static function money(float $amount): string
    {
        return 'S/ '.(floor($amount) === $amount ? number_format($amount, 0) : number_format($amount, 2));
    }

    public static function number(string $path): float
    {
        return (float) self::get($path, 0);
    }

    /** Datos del proveedor tal como se muestran en los documentos legales (por confirmar si faltan). */
    public static function provider(): array
    {
        return collect(LegalDocuments::PROVIDER_FIELDS)
            ->map(fn (string $label, string $key) => trim((string) self::get('proveedor.'.$key)) ?: '[por confirmar]')
            ->all();
    }

    /** Preguntas frecuentes (con marcas de precio ya reemplazadas). */
    public static function faqs(): array
    {
        return collect(self::get('contacto.faqs', []))
            ->map(fn (array $faq) => [self::t((string) $faq[0]), self::t((string) $faq[1])])
            ->all();
    }

    /**
     * Fotos de la tienda que se pueden reemplazar desde el panel: clave => [archivo original en public/, etiqueta, grupo].
     * Una foto subida reemplaza al archivo original en todas las páginas donde se usa (ver asset()); sin subir nada
     * se sigue usando el archivo original.
     */
    public const IMAGES = [
        // clave => [archivo original, etiqueta, zona, marca a la que pertenece (null = compartida por toda la tienda)]
        'site_logo' => ['images/explorar/logo-overshark.png', 'Logo de la pantalla de elección Hombre/Mujer', 'Marca del sitio', null],
        'site_icon' => [null, 'Ícono de la pestaña del navegador (favicon de la tienda y del panel)', 'Marca del sitio', null],
        'explorar_mar' => ['images/explorar/mar.jpg', 'Fondo de mar', 'Pantalla de elección', null],
        'explorar_hombre' => ['images/explorar/hombre-modelos.png', 'Modelos de Hombre', 'Pantalla de elección', 'overshark'],
        'explorar_mujer' => ['images/explorar/mujer-modelos.jpg', 'Modelos de Mujer', 'Pantalla de elección', 'overshark-girls'],
    ];

    /** Dónde se ve cada grupo de IMAGES (para el inventario de Admin → Banners). */
    public const IMAGE_WHERE = [
        'Marca del sitio' => 'Pestaña del navegador (tienda y panel) y logo de la pantalla de elección Hombre/Mujer. PNG, JPG, WEBP, SVG o ICO.',
        'Pantalla de elección' => 'Pantalla inicial donde la clienta elige Hombre o Mujer.',
    ];

    /** Sube una foto para el slot (y borra la anterior). */
    public static function replaceImage(string $key, \Illuminate\Http\UploadedFile $file): void
    {
        abort_unless(isset(self::IMAGES[$key]), 404);

        $page = PageContent::query()->firstOrNew(['slug' => self::SLUG]);
        $content = $page->content ?? [];

        if (! empty($content['images'][$key])) {
            Storage::disk('public')->delete($content['images'][$key]);
        }

        $content['images'][$key] = ImageOptimizer::storeUploaded($file, 'tienda', ImageOptimizer::BANNER_MAX_SIDE);
        $page->fill(['content' => $content])->save();
    }

    /** Quita la foto subida del slot: vuelve la original. */
    public static function restoreImage(string $key): void
    {
        abort_unless(isset(self::IMAGES[$key]), 404);

        $page = PageContent::query()->where('slug', self::SLUG)->first();
        $content = $page?->content ?? [];

        if (! empty($content['images'][$key])) {
            Storage::disk('public')->delete($content['images'][$key]);
            unset($content['images'][$key]);
            $page->fill(['content' => $content])->save();
        }
    }

    /** URL de una foto editable por su clave: la subida en el panel o, si no hay, el archivo original; null si falta. */
    public static function imageUrl(string $key): ?string
    {
        $uploaded = Arr::get(self::saved(), "images.{$key}");

        if ($uploaded && Storage::disk('public')->exists($uploaded)) {
            return '/storage/'.$uploaded;
        }

        $default = self::IMAGES[$key][0] ?? null;

        return $default && is_file(public_path($default)) ? asset($default) : null;
    }

    /**
     * Sustituto de asset() para las fotos de la tienda: si el archivo es una de las IMAGES y el admin subió otra, devuelve
     * la subida; en cualquier otro caso, la URL normal del archivo.
     */
    public static function asset(string $path): string
    {
        foreach (self::IMAGES as $key => [$default]) {
            if ($default === $path) {
                return self::imageUrl($key) ?? asset($path);
            }
        }

        return asset($path);
    }

    /**
     * Campos del panel, por grupo: [ruta, etiqueta, tipo (text|textarea|number|email|phone|toggle), máximo, ayuda].
     * Las preguntas frecuentes y los documentos legales se arman aparte (varias filas).
     */
    public static function schema(): array
    {
        $marks = 'Puedes usar {lima}, {agencia}, {desde}, {separo}, {separo_lima} y {combo}: se reemplazan por los valores vigentes.';

        return [
            'promos' => ['title' => 'Precio de combos', 'help' => 'Se usa en los textos de la tienda que llevan {combo} (por ejemplo en Nosotros y en las preguntas frecuentes). '.$marks, 'fields' => [
                ['promos.combo', 'Precio del combo', 'text', 40, 'Ej. 3 × S/ 50.'],
            ]],
            'envio' => ['title' => 'Envíos, adelanto y contraentrega', 'help' => 'Estos importes son los que se cobran en el checkout y los que se muestran en toda la tienda. Un envío en 0 es gratis. El recojo en almacén siempre es gratis.', 'fields' => [
                ['envio.home', 'Envío a domicilio en Lima (S/)', 'number', 999, ''],
                ['envio.agency', 'Envío a agencia Shalom (S/)', 'number', 999, ''],
                ['envio.deposit_home', 'Adelanto para separar el pedido · delivery (S/)', 'number', 999, 'Opción «Adelanto» del pago: se paga en el checkout y el saldo al recibir. 0 = sin opción de adelanto.'],
                ['envio.deposit_agency', 'Adelanto para separar el pedido · agencia Shalom (S/)', 'number', 999, 'Igual que el de delivery, para envíos a agencia.'],
                ['envio.cod_sin_adelanto', 'Contraentrega sin adelanto (solo delivery en Lima)', 'toggle', 0, 'Activo: en delivery a domicilio se puede elegir pagar todo al recibir (S/ 0 ahora). El recojo en almacén siempre se puede pagar al recoger.'],
            ]],
            'contacto' => ['title' => 'Contacto', 'help' => 'Datos de contacto del pie de página, de la página Contacto y del botón flotante de WhatsApp.', 'fields' => [
                ['contacto.email', 'Correo de atención', 'email', 120, ''],
                ['contacto.horario', 'Horario de atención', 'text', 80, ''],
                ['contacto.whatsapp', 'Número de WhatsApp', 'phone', 20, 'Un celular peruano de 9 dígitos se completa con +51. Si lo dejas vacío, el botón de WhatsApp no se muestra.'],
                ['contacto.whatsapp_message', 'Mensaje inicial de WhatsApp', 'text', 300, 'Lo que aparece escrito al abrir el chat. Vacío = «Hola Overshark, quiero información sobre sus productos.»'],
                ['contacto.titulo', 'Página Contacto · título', 'text', 60, ''],
                ['contacto.intro', 'Página Contacto · texto de la cabecera', 'textarea', 300, ''],
                ['contacto.form_titulo', 'Página Contacto · título del formulario', 'text', 60, ''],
                ['contacto.form_intro', 'Página Contacto · texto del formulario', 'textarea', 300, ''],
                ['contacto.enviado', 'Página Contacto · mensaje al enviar', 'textarea', 300, ''],
            ]],
            'proveedor' => ['title' => 'Datos del proveedor', 'help' => 'Aparecen en Términos y condiciones, Política de privacidad y Libro de Reclamaciones. Mientras estén vacíos se muestra «[por confirmar]».', 'fields' => [
                ['proveedor.razon_social', 'Razón social', 'text', 160, ''],
                ['proveedor.ruc', 'RUC', 'text', 11, '11 dígitos.'],
                ['proveedor.domicilio', 'Domicilio', 'text', 200, ''],
                ['proveedor.canal', 'Canal de atención', 'text', 160, 'Ej. correo o WhatsApp donde atiendes reclamos y derechos de datos.'],
            ]],
        ];
    }
}
