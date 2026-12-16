import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.js', 'resources/js/outfit-builder.js', 'resources/js/outfit-free.js', 'resources/js/outfit-proto.js', 'resources/js/bravos-outfit.js', 'resources/js/checkout.js', 'resources/js/combo-builder.js', 'resources/js/nosotros.js', 'resources/css/explore.css', 'resources/js/explore.js', 'resources/css/girls.css', 'resources/js/girls.js', 'resources/js/admin-datetime.js', 'resources/css/landing-hombre.css', 'resources/js/landing-hombre.js', 'resources/css/brand-home.css', 'resources/js/brand-home.js', 'resources/css/campaign.css', 'resources/css/navidad.css', 'resources/js/navidad.js'],
            refresh: true,
        }),
        tailwindcss(),
    ],
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
