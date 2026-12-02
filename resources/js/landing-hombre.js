// Portada de Overshark Hombre (web/partials/landing-hombre.blade.php · Figma 883:44963 con el hero Black Friday): intro
// del logo (una vez por sesión; ?intro la fuerza), entrada del hero, pausa de las cintas, revelado y carrusel de combos.
// Respeta "reducir movimiento".
const root = document.querySelector('[data-landing-hombre]');

if (root) {
    const reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    const $ = (selector, scope = root) => scope.querySelector(selector);
    const $$ = (selector, scope = root) => [...scope.querySelectorAll(selector)];
    const store = {
        get: (key) => { try { return sessionStorage.getItem(key); } catch { return null; } },
        set: (key, value) => { try { sessionStorage.setItem(key, value); } catch { /* sin almacenamiento: la intro se repite */ } },
    };
    const ease = 'cubic-bezier(.16,1,.3,1)';
    const hero = $('[data-lh-bf]');

    // Entrada del hero (se anima con `translate` para no pisar el `skew` del titular).
    const heroIn = () => {
        const parts = hero ? $$('[data-in]', hero) : [];
        parts.forEach((el) => { el.style.opacity = 1; });
        if (reduce) {
            return;
        }
        parts.forEach((el, i) => el.animate([{ opacity: 0, translate: '0 26px' }, { opacity: 1, translate: '0 0' }], { duration: 950, delay: 150 + i * 140, easing: ease, fill: 'backwards' }));
        const model = hero ? $('.lh-bf__model', hero) : null;
        model?.animate([{ opacity: 0, translate: '6% 0' }, { opacity: 1, translate: '0 0' }], { duration: 1300, delay: 120, easing: ease, fill: 'backwards' });
    };

    // Cintas animadas: el botón las pausa (y arrancan pausadas con «reducir movimiento»).
    const pause = hero ? $('[data-lh-bf-pause]', hero) : null;
    if (hero && pause) {
        const sync = (paused) => {
            hero.classList.toggle('is-paused', paused);
            const label = paused ? 'Activar animación' : 'Pausar animación';
            pause.title = label;
            pause.setAttribute('aria-label', label);
        };
        sync(reduce);
        pause.addEventListener('click', () => sync(!hero.classList.contains('is-paused')));
    }

    // Intro: el logo emerge del agua.
    const intro = document.querySelector('[data-lh-intro]');
    const forceIntro = /[?&]intro/.test(window.location.search);
    if (!intro || reduce || (!forceIntro && store.get('os-intro'))) {
        intro?.remove();
        heroIn();
    } else {
        intro.hidden = false;
        document.documentElement.style.overflow = 'hidden';
        const end = () => {
            if (!intro.isConnected || intro.classList.contains('is-out')) {
                return;
            }
            intro.classList.add('is-out');
            store.set('os-intro', '1');
            document.documentElement.style.overflow = '';
            setTimeout(heroIn, 250);
            setTimeout(() => intro.remove(), 950);
        };
        setTimeout(end, 2300);
        intro.addEventListener('click', end);
    }

    // Revelado al hacer scroll (una máscara recortada no "intersecta": se observa su contenedor).
    const observer = new IntersectionObserver((entries) => entries.forEach((entry) => {
        if (entry.isIntersecting) {
            (entry.target.lhReveal || entry.target).classList.add('is-in');
            observer.unobserve(entry.target);
        }
    }), { threshold: 0.15, rootMargin: '0px 0px -40px 0px' });
    $$('.rv').forEach((el) => observer.observe(el));
    $$('.rv-mask').forEach((el) => { el.parentElement.lhReveal = el; observer.observe(el.parentElement); });

    // Parallax de la foto editorial.
    const editorial = $('[data-lh-parallax]');
    if (editorial && !reduce) {
        const onScroll = () => {
            const rect = editorial.parentElement.getBoundingClientRect();
            editorial.style.transform = `translateY(${((rect.top + rect.height / 2 - window.innerHeight / 2) / window.innerHeight) * -5}%)`;
        };
        window.addEventListener('scroll', () => requestAnimationFrame(onScroll), { passive: true });
        onScroll();
    }

    // Carrusel de combos: avanza solo cada 5 s, se pausa con el mouse encima; los puntos llevan a cada combo.
    const slider = $('[data-lh-slider]');
    const track = slider ? $('[data-lh-slides]', slider) : null;
    if (slider && track) {
        const slides = $$('.lh-slide', track);
        const dotsBox = $('[data-lh-dots]', slider);
        const duration = 5000;
        let index = 0;
        let timer = 0;

        slides.forEach((_, i) => {
            const dot = document.createElement('button');
            dot.type = 'button';
            dot.setAttribute('aria-label', `Ir al combo ${i + 1}`);
            dot.addEventListener('click', () => go(i, true));
            dotsBox.appendChild(dot);
        });
        const dots = $$('button', dotsBox);
        const mark = (i) => {
            index = i;
            slides.forEach((slide, k) => slide.classList.toggle('is-active', k === i));
            dots.forEach((dot, k) => {
                dot.classList.remove('is-on');
                if (k === i) {
                    void dot.offsetWidth;
                    dot.classList.add('is-on');
                }
            });
        };
        const restart = () => {
            clearInterval(timer);
            if (!reduce && slides.length > 1) {
                timer = setInterval(() => { if (!slider.classList.contains('is-paused')) { go(index + 1); } }, duration);
            }
        };
        function go(i, byUser = false) {
            const target = (i + slides.length) % slides.length;
            track.scrollTo({ left: slides[target].offsetLeft - track.offsetLeft, behavior: reduce ? 'auto' : 'smooth' });
            mark(target);
            if (byUser) {
                restart();
            }
        }

        dotsBox.style.setProperty('--dur', `${duration}ms`);
        dotsBox.hidden = slides.length < 2;
        slider.addEventListener('pointerenter', () => slider.classList.add('is-paused'));
        slider.addEventListener('pointerleave', () => slider.classList.remove('is-paused'));
        track.addEventListener('keydown', (event) => {
            if (event.key === 'ArrowRight') { go(index + 1, true); }
            if (event.key === 'ArrowLeft') { go(index - 1, true); }
        });
        let settle;
        track.addEventListener('scroll', () => {
            clearTimeout(settle);
            settle = setTimeout(() => {
                const x = track.scrollLeft;
                let best = 0;
                let bestDistance = Infinity;
                slides.forEach((slide, k) => {
                    const distance = Math.abs(slide.offsetLeft - track.offsetLeft - x);
                    if (distance < bestDistance) { bestDistance = distance; best = k; }
                });
                if (best !== index) { mark(best); restart(); }
            }, 120);
        }, { passive: true });
        mark(0);
        restart();
    }
}
