// Public landings: header on scroll, a light hero parallax and section reveals (PLAN §5).
// Hiding only happens under html.motion, which the head script sets for customers who accept motion.
import { animate } from 'animejs/animation';
import { STAGGER_MS, staggerIndex } from './site/motion';

const root = document.documentElement;
root.classList.add('motion-ready');

const header = document.querySelector<HTMLElement>('.site-header');
const reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
const motion = root.classList.contains('motion');
// `let`: the editor can swap the cover for a new layout, so the image is looked up again.
let heroImg = document.querySelector<HTMLElement>('.hero-media img');
// Inner pages (catalog, product) have no hero behind the header, so it stays solid.
const solid = document.body.classList.contains('page-solid');

const onScroll = (): void => {
    const y = window.scrollY;

    header?.classList.toggle('scrolled', solid || y > 40);

    if (!heroImg?.isConnected) {
        heroImg = document.querySelector<HTMLElement>('.hero-media img');
    }

    if (heroImg && !reduce && y < window.innerHeight) {
        heroImg.style.transform = `translateY(${y * -0.08}px)`;
    }
};

window.addEventListener('scroll', onScroll, { passive: true });
onScroll();

const EASE = 'outQuart';

// The hero entrance lives in site.css, so the largest paint never waits for this script.
function revealOnScroll(): void {
    const items = document.querySelectorAll<HTMLElement>('.reveal');

    if (!('IntersectionObserver' in window)) {
        items.forEach((el) => el.classList.add('in'));

        return;
    }

    const io = new IntersectionObserver(
        (entries) => {
            entries
                .filter((entry) => entry.isIntersecting)
                .map((entry) => entry.target as HTMLElement)
                .sort((a, b) => (a.compareDocumentPosition(b) & Node.DOCUMENT_POSITION_FOLLOWING ? -1 : 1))
                .forEach((el, i) => {
                    io.unobserve(el);
                    const delay = staggerIndex(i) * STAGGER_MS;

                    // "Cómo comprar": the number pops and the line draws while the step rises.
                    if (el.parentElement?.classList.contains('steps')) {
                        el.style.setProperty('--d', `${delay + 180}ms`);
                        el.classList.add('lit');
                        el.parentElement.classList.add('drawn');
                    }

                    animate(el, {
                        opacity: [0, 1],
                        translateY: [16, 0],
                        duration: 600,
                        delay,
                        ease: EASE,
                        onComplete: () => {
                            el.classList.add('in');
                            el.style.removeProperty('opacity');
                            el.style.removeProperty('transform');
                        },
                    });
                });
        },
        { rootMargin: '0px 0px -8% 0px' },
    );

    items.forEach((el) => io.observe(el));
}

if (motion && !reduce) {
    revealOnScroll();
}
