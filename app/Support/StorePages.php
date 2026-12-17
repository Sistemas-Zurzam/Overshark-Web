<?php

namespace App\Support;

use App\Models\Admin\Producto;
use App\Models\PageContent;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;

/**
 * Páginas de la tienda editables desde Admin → Tienda online (portadas de las tres marcas y «Arma tu outfit»).
 *
 * Cada página tiene un esquema (secciones → campos) y sus valores por defecto: lo que se ve hoy, del prototipo
 * «overshark-web-completa». Lo guardado en el panel (PageContent, slug = la clave de la página) se pone encima; las
 * listas (diapositivas, prendas, tarjetas…) se reemplazan enteras. Las fotos por defecto son rutas de public/
 * («images/…»); las subidas, rutas del disco público («tienda/…»). Editor: Admin\StorePageController.
 *
 * Tipos de campo: text, textarea, number, toggle, image, select (options), product (prenda de Zazu), combo (combo de la
 * marca de la página) y list (fields: campos de cada elemento).
 */
class StorePages
{
    public const PAGES = [
        'portada-os' => ['group' => 'portadas', 'brand' => 'os', 'title' => 'Portada Overshark'],
        'portada-girls' => ['group' => 'portadas', 'brand' => 'girls', 'title' => 'Portada Overshark Girls'],
        'portada-bravos' => ['group' => 'portadas', 'brand' => 'bravos', 'title' => 'Portada Bravos'],
        'outfit-hombre' => ['group' => 'outfit', 'brand' => 'os', 'title' => 'Arma tu outfit · Hombre'],
        'outfit-girls' => ['group' => 'outfit', 'brand' => 'girls', 'title' => 'Arma tu outfit · Girls'],
        'outfit-bravos' => ['group' => 'outfit', 'brand' => 'bravos', 'title' => 'Arma tu outfit · Bravos'],
    ];

    public const BRAND_NAMES = ['os' => 'Overshark', 'girls' => 'Overshark Girls', 'bravos' => 'Bravos'];

    /** Marca para los combos (ComboCatalog::forStore). */
    public const COMBO_BRANDS = ['os' => 'Overshark', 'girls' => 'Girls', 'bravos' => 'Bravos'];

    public static function exists(string $page): bool
    {
        return isset(self::PAGES[$page]);
    }

    /** Contenido final de la página: lo guardado encima de los valores por defecto. */
    public static function content(string $page): array
    {
        return self::merge(self::defaults($page), PageContent::contentFor($page));
    }

    /** URL de una foto guardada: ruta de public/ («images/…»), subida al disco público o URL completa. */
    public static function url(?string $path): ?string
    {
        if (blank($path)) {
            return null;
        }
        if (preg_match('#^(https?:)?//#', $path) || str_starts_with($path, '/')) {
            return $path;
        }
        if (str_starts_with($path, 'images/')) {
            return asset($path);
        }

        return Storage::disk('public')->exists($path) ? '/storage/'.$path : null;
    }

    /** Enlace guardado: ruta relativa («/buscar?…») o URL completa; «whatsapp» es el chat de la tienda. */
    public static function link(?string $link): string
    {
        $link = trim((string) $link);

        return match (true) {
            $link === 'whatsapp' => \App\Models\BrandSetting::current()->whatsappUrl() ?: route('web.contact'),
            $link === '' => route('web.products.search'),
            str_starts_with($link, '/') => url($link),
            default => $link,
        };
    }

    // ---- Esquemas -------------------------------------------------------------------------------------------------

    public static function schema(string $page): array
    {
        return self::PAGES[$page]['group'] === 'outfit' ? self::outfitSchema() : self::portadaSchema(self::PAGES[$page]['brand']);
    }

    private static function portadaSchema(string $brand): array
    {
        $photo = 'Foto';
        $link = 'Ruta de la tienda («/buscar?categoria=polos») o una dirección completa.';

        return [
            ['key' => 'temporada', 'title' => 'Carrusel de temporada', 'help' => 'Primera sección de la portada: una foto de fondo por diapositiva y el texto encima (cambia cada 6 segundos). Cada diapositiva lleva a su combo y muestra su precio; si el combo está inactivo o sin stock, no se muestra. Si la marca tiene banners activos en Admin → Banners, los banners la reemplazan.', 'fields' => [
                ['key' => 'activo', 'label' => 'Mostrar el banner de Navidad (Papá Noel)', 'type' => 'toggle'],
                ['key' => 'oferta', 'label' => 'Oferta bajo «Regala Navidad»', 'type' => 'text', 'max' => 60, 'help' => 'Ej. «Hasta 50% de descuento». Escríbela solo cuando la campaña esté confirmada. Vacío = no se muestra ninguna oferta.'],
                ['key' => 'saludo', 'label' => 'Saludo en letra manuscrita', 'type' => 'text', 'max' => 40, 'help' => 'Ej. «Feliz Navidad». Se muestra con una estrella al lado. Vacío = sin saludo.'],
                ['key' => 'slides', 'label' => 'Diapositivas', 'type' => 'list', 'item' => 'Diapositiva', 'fields' => [
                    ['key' => 'imagen_escritorio', 'label' => 'Foto de fondo · computadora (1600 × 533)', 'type' => 'image'],
                    ['key' => 'imagen_celular', 'label' => 'Foto de fondo · celular (1080 × 1080)', 'type' => 'image'],
                    ['key' => 'grande', 'label' => 'Palabra grande', 'type' => 'text', 'max' => 30],
                    ['key' => 'sello', 'label' => 'Sello (texto del recuadro de color)', 'type' => 'text', 'max' => 30],
                    ['key' => 'descripcion', 'label' => 'Texto sobre el precio', 'type' => 'text', 'max' => 80, 'help' => 'Ej. «5 polos slim fit x». El precio sale del combo.'],
                    ['key' => 'boton', 'label' => 'Texto del botón', 'type' => 'text', 'max' => 40],
                    ['key' => 'ajuste', 'label' => 'Tamaño de la palabra grande (1 = normal)', 'type' => 'number', 'min' => 0.5, 'max' => 1.5, 'step' => 0.01, 'help' => 'Bájalo (p. ej. 0.85) si la palabra es larga y no entra.'],
                    ['key' => 'combo', 'label' => 'Combo al que lleva', 'type' => 'combo'],
                ]],
            ]],
            ['key' => 'beneficios', 'title' => 'Franja de beneficios', 'help' => 'Franja de color debajo del carrusel.', 'fields' => [
                ['key' => 'texto_1', 'label' => 'Texto 1', 'type' => 'text', 'max' => 60],
                ['key' => 'texto_2', 'label' => 'Texto 2', 'type' => 'text', 'max' => 60],
            ]],
            ['key' => 'perchero', 'title' => 'Perchero', 'help' => 'Prendas colgadas que giran al pasar el cursor; al tocarlas se abre su ficha para elegir color y talla. La etiqueta muestra el precio (o el descuento) de la prenda en la tienda, y «Sin stock» si no hay.', 'fields' => [
                ['key' => 'activo', 'label' => 'Mostrar el perchero', 'type' => 'toggle'],
                ['key' => 'etiqueta', 'label' => 'Texto pequeño de la ficha', 'type' => 'text', 'max' => 40, 'help' => 'Ej. «Overshark · Polos».'],
                ['key' => 'prendas', 'label' => 'Prendas', 'type' => 'list', 'item' => 'Prenda', 'fields' => [
                    ['key' => 'nombre', 'label' => 'Nombre', 'type' => 'text', 'max' => 40],
                    ['key' => 'producto', 'label' => 'Prenda de la tienda', 'type' => 'product'],
                    ['key' => 'color', 'label' => 'Color de la foto', 'type' => 'color', 'help' => 'La ficha empieza en este color si hay stock.'],
                    ['key' => 'foto_lateral', 'label' => 'Foto de costado (320 × 340, fondo transparente)', 'type' => 'image'],
                    ['key' => 'foto_colgada', 'label' => 'Foto de frente (320 × 340, fondo transparente)', 'type' => 'image'],
                    ['key' => 'tela', 'label' => 'Tela', 'type' => 'text', 'max' => 40],
                    ['key' => 'corte', 'label' => 'Corte', 'type' => 'text', 'max' => 40],
                    ['key' => 'texto', 'label' => 'Descripción de la ficha', 'type' => 'textarea', 'max' => 200],
                ]],
            ]],
            ['key' => 'categorias', 'title' => 'Categorías', 'help' => 'Tarjetas con foto que llevan a la tienda.', 'fields' => [
                ['key' => 'titulo', 'label' => 'Título de la sección', 'type' => 'text', 'max' => 40],
                ['key' => 'items', 'label' => 'Tarjetas', 'type' => 'list', 'item' => 'Tarjeta', 'fields' => [
                    ['key' => 'titulo', 'label' => 'Título', 'type' => 'text', 'max' => 30],
                    ['key' => 'texto', 'label' => 'Texto', 'type' => 'text', 'max' => 80],
                    ['key' => 'boton', 'label' => 'Texto del botón', 'type' => 'text', 'max' => 30],
                    ['key' => 'foto', 'label' => $photo.' (vertical, 4:5)', 'type' => 'image'],
                    ['key' => 'enlace', 'label' => 'Enlace', 'type' => 'text', 'max' => 255, 'help' => $link],
                ]],
            ]],
            ['key' => 'combos', 'title' => 'Arma tu combo', 'help' => 'Tarjetas de combos con su foto. El precio y el enlace salen del combo; si está inactivo o sin stock, la tarjeta no se muestra.', 'fields' => [
                ['key' => 'titulo', 'label' => 'Título de la sección', 'type' => 'text', 'max' => 40],
                ['key' => 'enlace', 'label' => 'Texto del enlace a todos los combos', 'type' => 'text', 'max' => 40, 'help' => '{n} se reemplaza por la cantidad de combos.'],
                ['key' => 'boton', 'label' => 'Texto del botón de cada tarjeta', 'type' => 'text', 'max' => 30],
                ['key' => 'items', 'label' => 'Combos', 'type' => 'list', 'item' => 'Combo', 'fields' => [
                    ['key' => 'titulo', 'label' => 'Título', 'type' => 'text', 'max' => 40],
                    ['key' => 'combo', 'label' => 'Combo', 'type' => 'combo'],
                    ['key' => 'foto', 'label' => $photo.' (5:4)', 'type' => 'image'],
                    ['key' => 'alt', 'label' => 'Descripción de la foto (para lectores de pantalla)', 'type' => 'text', 'max' => 160],
                ]],
            ]],
            ['key' => 'outfit', 'title' => 'Bloque «Arma tu outfit»', 'help' => 'Modelos que rotan con los looks de Arma tu outfit de esta marca y el botón a esa página.', 'fields' => [
                ['key' => 'activo', 'label' => 'Mostrar el bloque', 'type' => 'toggle'],
                ['key' => 'etiqueta', 'label' => 'Texto pequeño', 'type' => 'text', 'max' => 40],
                ['key' => 'titulo_1', 'label' => 'Título · línea 1', 'type' => 'text', 'max' => 30],
                ['key' => 'destacado', 'label' => 'Título · palabra destacada', 'type' => 'text', 'max' => 30],
                ['key' => 'titulo_2', 'label' => 'Título · línea 3', 'type' => 'text', 'max' => 30],
                ['key' => 'paso_1', 'label' => 'Paso 1', 'type' => 'text', 'max' => 30],
                ['key' => 'paso_2', 'label' => 'Paso 2', 'type' => 'text', 'max' => 30],
                ['key' => 'paso_3', 'label' => 'Paso 3', 'type' => 'text', 'max' => 30],
                ['key' => 'boton', 'label' => 'Texto del botón', 'type' => 'text', 'max' => 30],
            ]],
            ['key' => 'destacadas', 'title' => 'Prendas destacadas', 'help' => 'Tarjetas con foto de modelo (la segunda foto aparece al pasar el cursor). El precio sale de la tienda.', 'fields' => [
                ['key' => 'titulo', 'label' => 'Título de la sección', 'type' => 'text', 'max' => 40],
                ['key' => 'enlace', 'label' => 'Texto del enlace al catálogo', 'type' => 'text', 'max' => 40],
                ['key' => 'sello', 'label' => 'Sello de las tarjetas', 'type' => 'text', 'max' => 30, 'help' => 'Ej. «Combo S/ 99». Vacío = sin sello (si la prenda tiene descuento, se muestra el descuento).'],
                ['key' => 'items', 'label' => 'Prendas', 'type' => 'list', 'item' => 'Prenda', 'fields' => [
                    ['key' => 'producto', 'label' => 'Prenda de la tienda', 'type' => 'product'],
                    ['key' => 'nombre', 'label' => 'Nombre', 'type' => 'text', 'max' => 40],
                    ['key' => 'colores', 'label' => 'Colores (texto)', 'type' => 'text', 'max' => 80, 'help' => 'Ej. «Perla · Pacay».'],
                    ['key' => 'foto', 'label' => $photo.' (3:4)', 'type' => 'image'],
                    ['key' => 'foto_2', 'label' => 'Segunda foto (opcional)', 'type' => 'image'],
                ]],
            ]],
            ['key' => 'confianza', 'title' => 'Compra con confianza', 'help' => 'Puedes usar {lima}, {agencia} y {desde}: se reemplazan por los costos de envío vigentes. Enlace «whatsapp» = el chat de la tienda.', 'fields' => [
                ['key' => 'titulo', 'label' => 'Título de la sección', 'type' => 'text', 'max' => 40],
                ['key' => 'items', 'label' => 'Tarjetas', 'type' => 'list', 'item' => 'Tarjeta', 'fields' => [
                    ['key' => 'icono', 'label' => 'Ícono', 'type' => 'select', 'options' => ['truck' => 'Camión (envíos)', 'cash' => 'Billete (pagos)', 'chat' => 'Globo de chat (atención)']],
                    ['key' => 'titulo', 'label' => 'Título', 'type' => 'text', 'max' => 50],
                    ['key' => 'texto', 'label' => 'Texto', 'type' => 'textarea', 'max' => 200],
                    ['key' => 'boton', 'label' => 'Texto del enlace', 'type' => 'text', 'max' => 40],
                    ['key' => 'enlace', 'label' => 'Enlace', 'type' => 'text', 'max' => 255, 'help' => $link],
                ]],
            ]],
            ['key' => 'familia', 'title' => 'Otras tiendas de la familia', 'help' => 'Tarjetas de las otras marcas al final de la portada (la marca de esta portada no se muestra).', 'fields' => [
                ['key' => 'etiqueta', 'label' => 'Texto pequeño', 'type' => 'text', 'max' => 40],
                ['key' => 'titulo', 'label' => 'Título', 'type' => 'text', 'max' => 60],
                ['key' => 'texto', 'label' => 'Texto', 'type' => 'textarea', 'max' => 200],
                ['key' => 'items', 'label' => 'Tiendas', 'type' => 'list', 'item' => 'Tienda', 'fields' => [
                    ['key' => 'marca', 'label' => 'Marca', 'type' => 'select', 'options' => self::BRAND_NAMES],
                    ['key' => 'categoria', 'label' => 'Título (p. ej. «Hombre»)', 'type' => 'text', 'max' => 30],
                    ['key' => 'texto', 'label' => 'Texto', 'type' => 'text', 'max' => 120],
                    ['key' => 'foto', 'label' => $photo, 'type' => 'image'],
                    ['key' => 'logo', 'label' => 'Logo (se ve en blanco)', 'type' => 'image'],
                ]],
            ]],
        ];
    }

    private static function outfitSchema(): array
    {
        return [
            ['key' => 'textos', 'title' => 'Textos', 'help' => 'Título grande de la página.', 'fields' => [
                ['key' => 'titulo', 'label' => 'Título · línea 1', 'type' => 'text', 'max' => 30],
                ['key' => 'destacado', 'label' => 'Título · palabra destacada', 'type' => 'text', 'max' => 30],
            ]],
            ['key' => 'looks', 'title' => 'Looks', 'help' => 'Cada look es una foto de cuerpo entero con sus prendas, que se compran sueltas a su precio. Colores, tallas y stock salen de la tienda; un look con alguna prenda sin stock no se muestra. Si el color de la prenda no está a la venta, la clienta elige otro.', 'fields' => [
                ['key' => 'items', 'label' => 'Looks', 'type' => 'list', 'item' => 'Look', 'fields' => [
                    ['key' => 'nombre', 'label' => 'Nombre del look', 'type' => 'text', 'max' => 40],
                    ['key' => 'foto', 'label' => 'Foto · computadora (720 × 960, fondo transparente)', 'type' => 'image'],
                    ['key' => 'foto_celular', 'label' => 'Foto · celular (480 × 640, fondo transparente)', 'type' => 'image'],
                    ['key' => 'prendas', 'label' => 'Prendas del look', 'type' => 'list', 'item' => 'Prenda', 'fields' => [
                        ['key' => 'producto', 'label' => 'Prenda de la tienda', 'type' => 'product'],
                        ['key' => 'nombre', 'label' => 'Nombre que se muestra', 'type' => 'text', 'max' => 40, 'help' => 'Vacío = el nombre de la tienda.'],
                        ['key' => 'color', 'label' => 'Color de la foto', 'type' => 'color'],
                        ['key' => 'miniatura', 'label' => 'Miniatura (cuadrada)', 'type' => 'image'],
                    ]],
                ]],
            ]],
        ];
    }

    // ---- Opciones de los campos -----------------------------------------------------------------------------------

    /** Prendas de la tienda (nombre de Zazu => nombre visible). */
    public static function productOptions(): array
    {
        return Producto::query()->where('price', '>', 0)->whereNotNull('name')->distinct()->orderBy('name')->pluck('name')
            ->mapWithKeys(fn (string $name) => [$name => ProductName::title($name)])->all();
    }

    /** Colores de la tienda (para sugerir en los campos de color). */
    public static function colorOptions(): array
    {
        return Producto::query()->whereNotNull('color')->distinct()->orderBy('color')->pluck('color')->all();
    }

    /** Combos activos de la marca: id => «Nombre · S/ precio». */
    public static function comboOptions(string $brand): array
    {
        return ComboCatalog::forStore(mb_strtoupper(self::COMBO_BRANDS[$brand]))
            ->mapWithKeys(fn (array $card) => [(string) $card['id'] => $card['title'].' · '.BrandHome::money((float) $card['price']).' ('.$card['quantity'].' prendas)'])->all();
    }

    /**
     * Tarjeta del combo elegido (ComboCatalog::forStore) o null si no está a la venta. Acepta el id del combo o, en los
     * valores por defecto, sus prendas («SLIM FIT:5», «CLASICO:2,WAFFLE:3» o «choice:9»).
     */
    public static function combo(string $brand, mixed $value): ?array
    {
        if (blank($value)) {
            return null;
        }
        $comboBrand = self::COMBO_BRANDS[$brand] ?? $brand;

        return is_numeric($value)
            ? ComboCatalog::forStore(mb_strtoupper($comboBrand))->firstWhere('id', (int) $value)
            : XmasCampaign::combo($comboBrand, (string) $value);
    }

    // ---- Valores por defecto (lo que se ve hoy) -------------------------------------------------------------------

    public static function defaults(string $page): array
    {
        $brand = self::PAGES[$page]['brand'];

        return self::PAGES[$page]['group'] === 'outfit' ? self::outfitDefaults($brand) : self::portadaDefaults($brand);
    }

    private static function portadaDefaults(string $brand): array
    {
        $img = fn (string $path) => 'images/inicio/'.$path;
        $shop = ['os' => '/buscar?linea=hombre', 'girls' => '/buscar?linea=mujer', 'bravos' => '/buscar?marca=BRAVOS'][$brand];
        $slides = [
            'os' => [
                ['5-slim-fit', 'Slim', 'Fit', '5 polos slim fit x', 'Ver combo Slim Fit', 1, 'SLIM FIT:5'],
                ['2-camisero-pique-2-slim-fit', 'Piqué', '+ Slim Fit', '2 camiseros piqué + 2 slim fit x', 'Ver combo Piqué', 1, 'CAMISERO PIKE:2,SLIM FIT:2'],
                ['5-clasicos-waffle', 'Clásicos', 'Waffle', '5 polos clásicos waffle x', 'Ver combo Waffle', 1, 'WAFFLE:5'],
                ['9-clasicos-jersey', 'Clásicos', 'Jersey', '9 polos clásicos jersey x', 'Ver combo Jersey', 1, 'CLASICO:9'],
                ['2-mom-jeans-2-slim-fit', 'Mom Jeans', '+ Slim Fit', '2 mom jeans + 2 slim fit x', 'Ver combo Mom Jeans', 0.87, 'JEANS:2,SLIM FIT:2'],
            ],
            'girls' => [
                ['girls-corta-9', 'Manga', 'Corta', '9 baby tees manga corta x', 'Ver combo Manga Corta', 1, 'choice:9'],
                ['girls-manga-larga-7', 'Manga', 'Larga', '7 baby tees manga larga x', 'Ver combo Manga Larga', 1, 'choice:7'],
                ['girls-combinaciones-8', 'Arma tu', 'Combo', '8 prendas a elección x', 'Ver combinaciones', 1, 'choice:8'],
            ],
            'bravos' => [
                ['bravos-3-poleras-neru', 'Poleras', 'Neru', '3 poleras Neru x', 'Ver combo Neru', 1, 'POLERA NERU:3'],
                ['bravos-3-pantalones-bratz', 'Pantalones', 'Bratz', '3 pantalones Bratz x', 'Ver combo Bratz', 0.8, 'PANTALON BRATZ:3'],
                ['bravos-2-catania-2-neru', 'Catania', '+ Neru', '2 Catania + 2 Neru x', 'Ver combo Catania + Neru', 1, 'PANTALONES CATANIA:2,POLERA NERU:2'],
            ],
        ][$brand];
        $rackFolder = ['os' => 'polo-', 'girls' => 'perchero-girls/girls-', 'bravos' => 'perchero-bravos/bravos-'][$brand];
        $rack = [
            'os' => [
                ['jersey', 'Clásico Jersey', 'CLASICO', 'DENIM', 'Jersey de algodón', 'Corte regular', 'Suave y liviano. El polo de todos los días, fácil de combinar.'],
                ['waffle', 'Clásico Waffle', 'WAFFLE', 'PERLA', 'Waffle', 'Corte regular', 'Tejido con textura en relieve que da cuerpo sin dar calor.'],
                ['slim', 'Slim Fit', 'SLIM FIT', 'NEGRO', 'Jersey con elastano', 'Ajustado al cuerpo', 'Se ciñe al torso y a los brazos. También en combo de 5.'],
                ['camisero-waffle', 'Camisero Waffle', 'WAFFLE CAMISERO', 'NEGRO', 'Waffle', 'Corte regular con cuello', 'Cuello camisero abierto en V, sin botones.'],
                ['camisero-pique', 'Camisero Piqué', 'CAMISERO PIKE', 'BLANCO', 'Piqué', 'Corte regular con cuello', 'El clásico polo con cuello en piqué, firme y fresco.'],
                ['chino-waffle', 'Cuello Chino Waffle', 'CUELLO CHINO WAFFLE', 'VERDE', 'Waffle', 'Corte regular, cuello chino', 'Cuello mao sin solapa y tejido waffle. También en combo.'],
                ['chino-pique', 'Cuello Chino Piqué', 'CUELLO CHINO', 'BEIGE', 'Piqué', 'Corte regular, cuello chino', 'Cuello mao en piqué, limpio y moderno.'],
                ['jersey-larga', 'Jersey manga larga', 'JERSEY MANGA LARGA', 'BEIGE', 'Jersey de algodón', 'Corte regular', 'El básico de jersey en manga larga para las noches frescas.'],
                ['waffle-larga', 'Waffle manga larga', 'WAFFLE MANGA LARGA', 'VINO', 'Waffle', 'Corte regular', 'Textura waffle en manga larga, abriga sin pesar.'],
                ['pique-larga', 'Piqué manga larga', 'CAMISERO PIKE MANGA', 'MARINO', 'Piqué', 'Corte regular', 'Piqué firme en manga larga, se ve bien con jean o pantalón.'],
            ],
            'girls' => [
                ['baby-tee', 'Baby Tee', 'BABY TY', 'NEGRO', 'Algodón rib', 'Corto y ajustado', ''],
                ['baby-tee-blanco', 'Baby Tee', 'BABY TY', 'BLANCO', 'Algodón rib', 'Corto y ajustado', ''],
                ['baby-tee-rosado', 'Baby Tee', 'BABY TY', 'ROSA', 'Algodón rib', 'Corto y ajustado', ''],
                ['manga-larga', 'Baby Tee Manga Larga', 'BABY TY MANGA', 'ROSA', 'Algodón rib', 'Corto y ajustado', ''],
                ['manga-larga-lila', 'Baby Tee Manga Larga', 'BABY TY MANGA', 'LILA', 'Algodón rib', 'Corto y ajustado', ''],
                ['escote', 'Baby Tee con Escote', 'BABY TY ESCOTE', 'NEGRO', 'Algodón rib', 'Corto y ajustado', ''],
                ['manga-larga-escote', 'Baby Tee Escote Manga Larga', 'BABY TY ESCOTADO MANGA', 'PERLA', 'Algodón rib', 'Corto y ajustado', ''],
                ['top-rib', 'Top Rib', 'TOP RIB', 'NEGRO', 'Algodón rib', 'Corto y ajustado', ''],
                ['top-rib-larga', 'Top Rib Manga Larga', 'TOP RIB MANGA', 'VINO', 'Algodón rib', 'Corto y ajustado', ''],
                ['top-basico', 'Top Básico', 'TOP RIB CERO', 'BLANCO', 'Algodón rib', 'Corto y ajustado', ''],
            ],
            'bravos' => [
                ['neru-negro', 'Polera Neru', 'POLERA NERU', 'NEGRO', '', 'Silueta amplia', ''],
                ['boxy-vino', 'Polera Boxy Fit', 'POLERA BOXYFIT', 'VINO', '', 'Boxy fit', ''],
                ['bratz-beige', 'Pantalón Bratz', 'PANTALON BRATZ', 'BEIGE', '', 'Pierna amplia', ''],
                ['catania-negro', 'Pantalón Catania', 'PANTALONES CATANIA', 'NEGRO', '', 'Pierna amplia', ''],
            ],
        ][$brand];
        $categories = [
            'os' => [
                ['Camisas', 'Frescas y con caída natural.', 'cat-camisas.jpg', $shop.'&categoria=camisas'],
                ['Polos', 'El básico de todos los días.', 'os-clasico.jpg', $shop.'&categoria=polos'],
                ['Jeans', 'Para combinar con todo.', 'os-jeans-azul-cristal.webp', $shop.'&categoria=jeans'],
            ],
            'girls' => [
                ['Baby tees', 'Corto y ajustado, para todo.', 'g-baby.jpg', $shop.'&categoria=baby-tees'],
                ['Manga larga', 'El baby tee para los días frescos.', 'g-baby-manga.jpg', $shop.'&q=manga'],
                ['Tops', 'Básicos para combinar.', 'g-top.jpg', $shop.'&categoria=tops'],
            ],
            'bravos' => [
                ['Poleras', 'Neru y Boxy Fit, silueta amplia.', 'br-neru.jpg', $shop.'&categoria=poleras'],
                ['Pantalones', 'Bratz y Catania, pierna amplia.', 'br-bratz.jpg', $shop.'&categoria=pantalones'],
                ['Combos', 'Arma tu combo desde S/ 99.', 'br-boxy.jpg', '/combos?marca=Bravos'],
            ],
        ][$brand];
        $combos = [
            'os' => [
                ['flat-os-9clasico.jpg', '9 Clásicos Jersey', 'CLASICO:9', 'Nueve polos clásicos jersey doblados'],
                ['flat-os-4camw.jpg', '4 Camiseros Waffle', 'WAFFLE CAMISERO:4', 'Cuatro camiseros waffle doblados'],
                ['flat-os-2mom-colores.jpg', '2 Mom Jeans', 'JEANS:2', 'Dos mom jeans doblados'],
            ],
            'girls' => [
                ['girls-combo-manga-corta-flat-lay.webp', '9 Manga corta', 'choice:9', 'Tres baby tees de manga corta en negro, rosa con escote amplio y hueso'],
                ['girls-combo-manga-larga-flat-lay.webp', '7 Manga larga', 'choice:7', 'Tres baby tees de manga larga en vino, negro con escote en V y gris melange'],
                ['girls-combo-combinaciones-flat-lay.webp', '8 Combinaciones', 'choice:8', 'Baby tee rosa, top rib negro sin mangas y top rib hueso de manga larga'],
            ],
            'bravos' => [
                ['bravos-combo-3neru-flat-lay.webp', '3 Poleras Neru', 'POLERA NERU:3', 'Tres poleras Neru en negro, azul y gris'],
                ['bravos-combo-2neru-2boxy-flat-lay.webp', '2 Neru + 2 Boxy', 'POLERA BOXYFIT:2,POLERA NERU:2', 'Dos poleras Neru y dos poleras Boxy Fit'],
                ['bravos-combo-3bratz-flat-lay.webp', '3 Pantalones Bratz', 'PANTALON BRATZ:3', 'Tres pantalones Bratz en azul, negro y gris'],
            ],
        ][$brand];
        $featured = [
            'os' => [
                ['WAFFLE', 'Waffle', 'Perla · Pacay', 'destacadas/dest-os-waffle-1.jpg', 'destacadas/dest-os-waffle-2.jpg'],
                ['CLASICO', 'Clásico Jersey', 'Negro · Vino', 'destacadas/dest-os-clasico-1.jpg', 'destacadas/dest-os-clasico-2.jpg'],
                ['WAFFLE CAMISERO', 'Camisero Waffle', 'Negro · Vino', 'destacadas/dest-os-cam-waffle-1.jpg', 'destacadas/dest-os-cam-waffle-2.jpg'],
                ['CAMISERO PIKE', 'Camisero Piqué', 'Perla · Botella', 'destacadas/dest-os-cam-pique-1.jpg', 'destacadas/dest-os-cam-pique-2.jpg'],
            ],
            'girls' => [
                ['BABY TY', 'Baby Tee', 'Negro · Blanco · Rosado', 'categorias/g-baby.jpg', ''],
                ['BABY TY MANGA', 'Baby Tee Manga Larga', 'Negro · Blanco · Rosado · Lila', 'categorias/g-baby-manga.jpg', ''],
                ['BABY TY ESCOTE', 'Baby Tee con Escote', 'Negro · Celeste · Rosado', 'categorias/g-baby-escote.jpg', ''],
                ['TOP RIB CERO', 'Top Básico', 'Negro · Blanco · Rosado', 'categorias/g-top.jpg', ''],
            ],
            'bravos' => [
                ['POLERA NERU', 'Polera Neru', 'Perla · Beige · Vino · Verde · Negro', 'categorias/br-neru.jpg', ''],
                ['POLERA BOXYFIT', 'Polera Boxy Fit', 'Perla · Beige · Vino · Verde · Negro', 'categorias/br-boxy.jpg', ''],
                ['PANTALON BRATZ', 'Pantalón Bratz', 'Perla · Beige · Azul · Melange · Negro', 'categorias/br-bratz.jpg', ''],
                ['PANTALONES CATANIA', 'Pantalón Catania', 'Beige · Negro · Azul · Topo · Gris', 'categorias/br-catania.jpg', ''],
            ],
        ][$brand];

        return [
            'temporada' => [
                'activo' => true,
                'saludo' => 'Feliz Navidad',
                'oferta' => 'Hasta 50% de descuento',
                'slides' => array_map(fn (array $s) => [
                    'imagen_escritorio' => 'images/navidad/fondo-'.$s[0].'-escritorio.webp',
                    'imagen_celular' => 'images/navidad/fondo-'.$s[0].'-movil.webp',
                    'grande' => $s[1], 'sello' => $s[2], 'descripcion' => $s[3], 'boton' => $s[4], 'ajuste' => $s[5], 'combo' => $s[6],
                ], $slides),
            ],
            'beneficios' => [
                'texto_1' => 'Envíos a todo el Perú',
                'texto_2' => ['os' => 'Compra por prenda o en combo', 'girls' => 'Combos de baby tees desde S/ 99', 'bravos' => 'Combos desde S/ 99'][$brand],
            ],
            'perchero' => [
                'activo' => true,
                'etiqueta' => ['os' => 'Overshark · Polos', 'girls' => 'Overshark Girls', 'bravos' => 'Bravos Urban'][$brand],
                'prendas' => array_map(fn (array $r) => [
                    'nombre' => $r[1], 'producto' => $r[2], 'color' => $r[3],
                    'foto_lateral' => $img($rackFolder.'lateral-'.$r[0].'.webp'), 'foto_colgada' => $img($rackFolder.'colgado-'.$r[0].'.webp'),
                    'tela' => $r[4], 'corte' => $r[5], 'texto' => $r[6],
                ], $rack),
            ],
            'categorias' => [
                'titulo' => 'Categorías',
                'items' => array_map(fn (array $c) => ['titulo' => $c[0], 'texto' => $c[1], 'boton' => 'Ver '.mb_strtolower($c[0]).' →', 'foto' => $img('categorias/'.$c[2]), 'enlace' => $c[3]], $categories),
            ],
            'combos' => [
                'titulo' => 'Arma tu combo',
                'enlace' => 'Ver los {n} combos',
                'boton' => 'Armar combo',
                'items' => array_map(fn (array $c) => ['titulo' => $c[1], 'combo' => $c[2], 'foto' => $img('combos/'.$c[0]), 'alt' => $c[3]], $combos),
            ],
            'outfit' => [
                'activo' => $brand !== 'os',
                'etiqueta' => 'Arma tu outfit · 01',
                'titulo_1' => 'Arma tu', 'destacado' => 'outfit', 'titulo_2' => 'en 3 toques',
                'paso_1' => 'Elige el look', 'paso_2' => 'Tu talla', 'paso_3' => 'Listo',
                'boton' => 'Armar mi outfit',
            ],
            'destacadas' => [
                'titulo' => 'Prendas destacadas',
                'enlace' => 'Ver todo el catálogo',
                'sello' => ['os' => '', 'girls' => 'Combo S/ 99', 'bravos' => '3 x S/ 99'][$brand],
                'items' => array_map(fn (array $f) => ['producto' => $f[0], 'nombre' => $f[1], 'colores' => $f[2], 'foto' => $img($f[3]), 'foto_2' => $f[4] ? $img($f[4]) : ''], $featured),
            ],
            'confianza' => [
                'titulo' => 'Compra con confianza',
                'items' => [
                    ['icono' => 'truck', 'titulo' => 'Envíos a todo el Perú', 'texto' => 'Delivery en Lima: {lima}. Agencia Shalom: {agencia}. Recojo en almacén gratis.', 'boton' => 'Ver opciones de envío', 'enlace' => '/contacto#faq'],
                    ['icono' => 'cash', 'titulo' => 'Métodos de pago', 'texto' => 'Consulta las opciones de contraentrega, Yape, Plin y transferencia.', 'boton' => 'Ver métodos de pago', 'enlace' => '/contacto#faq'],
                    ['icono' => 'chat', 'titulo' => 'Atención al cliente', 'texto' => 'Resolvemos consultas sobre tallas, entregas y pedidos.', 'boton' => 'Contactar a Overshark', 'enlace' => 'whatsapp'],
                ],
            ],
            'familia' => [
                'etiqueta' => 'Familia Overshark',
                'titulo' => 'Otras tiendas de nuestra familia',
                'texto' => 'Diseñamos prendas fáciles de combinar para que puedas vestirte a tu manera, todos los días.',
                'items' => [
                    ['marca' => 'os', 'categoria' => 'Hombre', 'texto' => 'Polos, camiseros y denim para todos los días.', 'foto' => $img('familia/hero-campana-jersey.jpg'), 'logo' => $img('familia/nav-logo-overshark.png')],
                    ['marca' => 'girls', 'categoria' => 'Mujer', 'texto' => 'Baby tees y tops para combinar con tus prendas favoritas.', 'foto' => $img('familia/hero-manga-corta.webp'), 'logo' => $img('familia/nav-logo-girls.png')],
                    ['marca' => 'bravos', 'categoria' => 'Urbano', 'texto' => 'Poleras y pantalones de silueta amplia.', 'foto' => $img('familia/bravos-neru-boxy.webp'), 'logo' => $img('familia/nav-logo-bravos.png')],
                ],
            ],
        ];
    }

    private static function outfitDefaults(string $brand): array
    {
        $folder = 'images/inicio/outfit/'.['os' => 'hombre', 'girls' => 'girls', 'bravos' => 'bravos'][$brand];
        $looks = [
            'os' => [
                ['01', 'Waffle vino', [['CAMISA WAFFLE', 'Camisa Waffle', 'VINO', 'prenda-01-top.webp'], ['JEANS', 'Mom Jeans Clásico', 'CELESTE', 'prenda-05-jean.webp']]],
                ['02', 'Denim oscuro', [['SLIM FIT', 'Polo Slim Fit', 'NEGRO', 'prenda-02-polo.webp'], ['JEANS', 'Mom Jeans Clásico', 'MADERA', 'prenda-02-jean.webp']]],
                ['03', 'Cuello chino', [['CUELLO CHINO WAFFLE', 'Cuello Chino Waffle', 'BOTELLA', 'prenda-03-top.webp'], ['JEANS', 'Mom Jeans Clásico', 'CELESTE', 'prenda-05-jean.webp']]],
                ['04', 'Básico negro', [['CLASICO', 'Polo Clásico Jersey', 'NEGRO', 'prenda-04-top.webp'], ['JEANS', 'Mom Jeans Clásico', 'CELESTE', 'prenda-05-jean.webp']]],
                ['05', 'Denim claro', [['SLIM FIT', 'Polo Slim Fit', 'NEGRO', 'prenda-05-polo.webp'], ['JEANS', 'Mom Jeans Clásico', 'CELESTE', 'prenda-05-jean.webp']]],
                ['06', 'Manga larga', [['JERSEY MANGA LARGA', 'Jersey Manga Larga', 'BEIGE', 'prenda-06-top.webp'], ['JEANS', 'Mom Jeans Clásico', 'MADERA', 'prenda-02-jean.webp']]],
                ['07', 'Piqué claro', [['CAMISERO PIKE', 'Camisero Piqué', 'PERLA', 'prenda-07-top.webp'], ['JEANS', 'Mom Jeans Clásico', 'MADERA', 'prenda-02-jean.webp']]],
                ['08', 'Slim rosa', [['SLIM FIT', 'Polo Slim Fit', '', 'prenda-08-top.webp'], ['JEANS', 'Mom Jeans Clásico', 'CELESTE', 'prenda-05-jean.webp']]],
            ],
            'girls' => [
                ['g01', 'Básico negro', [['BABY TY', 'Baby Tee', 'NEGRO', 'prenda-g01-top.webp'], ['PANTALON BRATZ', 'Pantalón Bratz', 'AZUL', 'prenda-g01-pant.webp']]],
                ['g02', 'Manga larga rosa', [['BABY TY MANGA', 'Baby Tee Manga Larga', 'P. ROSA', 'prenda-g02-top.webp'], ['PANTALON BRATZ', 'Pantalón Bratz', '', 'prenda-g02-pant.webp']]],
                ['g03', 'Escote y beige', [['BABY TY ESCOTE', 'Baby Tee con Escote', 'NEGRO', 'prenda-g03-top.webp'], ['PANTALONES CATANIA', 'Pantalón Catania', 'BEIGE', 'prenda-g03-pant.webp']]],
                ['g04', 'Negro y gris', [['TOP RIB CERO', 'Top Básico', 'NEGRO', 'prenda-g04-top.webp'], ['PANTALON BRATZ', 'Pantalón Bratz', 'MELANGE', 'prenda-g04-pant.webp']]],
                ['g05', 'Lila y azul', [['BABY TY MANGA', 'Baby Tee Manga Larga', '', 'prenda-g05-top.webp'], ['PANTALON BRATZ', 'Pantalón Bratz', 'AZUL', 'prenda-g05-pant.webp']]],
                ['g06', 'Blanco y negro', [['TOP RIB CERO', 'Top Básico', 'PERLA', 'prenda-g06-top.webp'], ['PANTALONES CATANIA', 'Pantalón Catania', 'NEGRO', 'prenda-g06-pant.webp']]],
            ],
            'bravos' => [
                ['b01', 'Neru y Bratz', [['POLERA NERU', 'Polera Neru', 'NEGRO', 'br-neru-negro.jpg'], ['PANTALON BRATZ', 'Pantalón Bratz', 'MELANGE', 'br-bratz-melange.jpg']]],
                ['b02', 'Boxy Fit y Catania', [['POLERA BOXYFIT', 'Polera Boxy Fit', 'VINO', 'br-boxy-vino.jpg'], ['PANTALONES CATANIA', 'Pantalón Catania', 'BEIGE', 'br-catania-beige.jpg']]],
            ],
        ][$brand];

        return [
            'textos' => ['titulo' => 'Arma tu', 'destacado' => 'outfit'],
            'looks' => [
                'items' => array_map(fn (array $look) => [
                    'nombre' => $look[1],
                    'foto' => "{$folder}/look-{$look[0]}.webp",
                    'foto_celular' => "{$folder}/look-{$look[0]}-sm.webp",
                    'prendas' => array_map(fn (array $item) => ['producto' => $item[0], 'nombre' => $item[1], 'color' => $item[2], 'miniatura' => "{$folder}/{$item[3]}"], $look[2]),
                ], $looks),
            ],
        ];
    }

    /** Lo guardado encima de lo por defecto; las listas (arrays con índices 0..n) se reemplazan enteras. */
    public static function merge(array $defaults, array $saved): array
    {
        foreach ($saved as $key => $value) {
            $defaults[$key] = is_array($value) && isset($defaults[$key]) && is_array($defaults[$key]) && ! array_is_list($defaults[$key])
                ? self::merge($defaults[$key], $value)
                : $value;
        }

        return $defaults;
    }
}
