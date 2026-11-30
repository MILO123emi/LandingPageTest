// Public landings: header on scroll, a light hero parallax, the hero entrance and section reveals (PLAN §5).
// Hiding only happens under html.motion, which the head script sets for customers who accept motion.
import { animate } from 'animejs/animation';
import { createTimeline } from 'animejs/timeline';
import { STAGGER_MS, staggerIndex, wordTokens } from './site/motion';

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

/** Wraps each word of a plain-text title in a span; the heading keeps its full text as its name. */
function splitTitle(title: HTMLElement): HTMLElement[] {
    const text = title.textContent ?? '';

    if (title.children.length > 0 || text.trim() === '') {
        return [];
    }

    const inner = document.createElement('span');
    inner.setAttribute('aria-hidden', 'true');
    const words: HTMLElement[] = [];

    for (const token of wordTokens(text.trim())) {
        if (/^\s+$/.test(token)) {
            inner.append(' ');
            continue;
        }

        const word = document.createElement('span');
        word.className = 'word';
        word.textContent = token;
        inner.append(word);
        words.push(word);
    }

    title.setAttribute('aria-label', text.trim());
    title.replaceChildren(inner);
    title.classList.add('split');

    return words;
}

function heroEntrance(hero: HTMLElement): void {
    const rise = { opacity: [0, 1], translateY: [18, 0], duration: 560, ease: EASE };
    const title = hero.querySelector<HTMLElement>('h1');
    const words = title ? splitTitle(title) : [];
    const timeline = createTimeline();

    if (!hero.classList.contains('hero-split')) {
        timeline.add(hero.querySelector('.hero-media')!, { scale: [1.06, 1], duration: 1400, ease: 'outExpo' }, 0);
    }

    const eyebrow = hero.querySelector('.eyebrow');

    if (eyebrow) {
        timeline.add(eyebrow, rise, 120);
    }

    if (words.length > 0) {
        words.forEach((word, i) => timeline.add(word, rise, 220 + i * 40));
    } else if (title) {
        timeline.add(title, rise, 220);
    }

    const rest = [hero.querySelector(':scope .wrap > p:not(.eyebrow)'), hero.querySelector('.hero-actions')].filter(
        (el): el is Element => el !== null,
    );
    rest.forEach((el, i) => timeline.add(el, rise, `-=${i === 0 ? 380 : 420}`));
}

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
    const hero = document.querySelector<HTMLElement>('.hero');

    if (hero) {
        heroEntrance(hero);
    }

    revealOnScroll();
}
