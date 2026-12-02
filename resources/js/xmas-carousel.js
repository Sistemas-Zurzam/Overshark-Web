// Carrusel navideño del inicio (web/partials/xmas-carousel.blade.php): cambia de combo cada 6 s; se detiene con el
// cursor o el foco encima, con la pestaña oculta o con movimiento reducido. Los puntos eligen la diapositiva.
document.querySelectorAll('[data-xmas]').forEach((banner) => {
    const slides = [...banner.querySelectorAll('[data-xmas-slide]')];
    const dots = [...banner.querySelectorAll('[data-xmas-show]')];
    if (slides.length < 2) return;

    let current = 0;
    const show = (index) => {
        current = index;
        slides.forEach((slide, position) => slide.toggleAttribute('data-active', position === index));
        dots.forEach((dot, position) => dot.setAttribute('aria-pressed', String(position === index)));
    };
    dots.forEach((dot, index) => dot.addEventListener('click', () => show(index)));

    let touchStart = null;
    banner.addEventListener('touchstart', (event) => {
        touchStart = [event.changedTouches[0].clientX, event.changedTouches[0].clientY];
    }, { passive: true });
    banner.addEventListener('touchend', (event) => {
        if (!touchStart) return;
        const dx = event.changedTouches[0].clientX - touchStart[0];
        const dy = event.changedTouches[0].clientY - touchStart[1];
        touchStart = null;
        if (Math.abs(dx) > 45 && Math.abs(dx) > Math.abs(dy) * 1.5) {
            show((current + (dx < 0 ? 1 : slides.length - 1)) % slides.length);
        }
    }, { passive: true });

    if (matchMedia('(prefers-reduced-motion: reduce)').matches) return;
    setInterval(() => {
        if (document.hidden || banner.matches(':hover, :focus-within')) return;
        show((current + 1) % slides.length);
    }, 6000);
});
