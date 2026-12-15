function initNewsCarousel(carousel) {
    const slides = [...carousel.querySelectorAll('[data-news-slide]')];
    if (slides.length === 0) {
        return;
    }

    const stage = carousel.querySelector('[data-news-stage]');
    const links = [...carousel.querySelectorAll('[data-news-select]')];
    const controls = carousel.querySelector('[data-news-controls]');
    const motion = window.matchMedia('(prefers-reduced-motion: reduce)');
    let current = 0;
    let timer;
    let hovered = false;

    const show = (index) => {
        const previous = current;
        slides[previous].hidden = true;
        links[previous].removeAttribute('aria-current');

        current = (index + slides.length) % slides.length;
        const slide = slides[current];
        slide.hidden = false;
        links[current].setAttribute('aria-current', 'true');

        if (previous !== current && !motion.matches) {
            slide.animate([
                { opacity: 0, transform: 'translateX(0.65rem)' },
                { opacity: 1, transform: 'translateX(0)' },
            ], { duration: 260, easing: 'ease-out' });
        }
    };

    const schedule = () => {
        window.clearTimeout(timer);
        if (slides.length < 2 || motion.matches || hovered || document.hidden || stage.contains(document.activeElement)) {
            return;
        }

        timer = window.setTimeout(() => {
            show(current + 1);
            schedule();
        }, 6500);
    };

    links.forEach((link, index) => {
        link.addEventListener('click', (event) => {
            if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
                return;
            }

            event.preventDefault();
            show(index);
            slides[index].querySelector('[data-news-heading]').focus({ preventScroll: true });
            stage.scrollIntoView({ block: 'nearest' });
            schedule();
        });
    });

    if (!controls) {
        return;
    }

    controls.hidden = false;
    controls.classList.add('flex');

    controls.querySelector('[data-news-previous]').addEventListener('click', () => {
        show(current - 1);
        schedule();
    });
    controls.querySelector('[data-news-next]').addEventListener('click', () => {
        show(current + 1);
        schedule();
    });

    stage.addEventListener('mouseenter', () => {
        hovered = true;
        schedule();
    });
    stage.addEventListener('mouseleave', () => {
        hovered = false;
        schedule();
    });
    stage.addEventListener('focusin', schedule);
    stage.addEventListener('focusout', () => window.requestAnimationFrame(schedule));
    document.addEventListener('visibilitychange', schedule);
    motion.addEventListener('change', schedule);

    schedule();
}

function initNewsCascade(cascade) {
    const viewport = cascade.querySelector('[data-cascade-viewport]');
    const cards = [...cascade.querySelector('[data-cascade-content]').children];
    const menu = cascade.closest('section').querySelector('[data-cascade-menu]');
    const motion = window.matchMedia('(prefers-reduced-motion: reduce)');
    const speeds = [24, 27, 22, 26, 23];
    const observer = new ResizeObserver(refresh);
    let columns = [];
    let frame;
    let previousTime;

    const wrap = (offset, length) => ((offset % length) + length) % length;

    function normalize(column) {
        const { scroller, start, length } = column;
        const offset = Math.round(scroller.scrollTop) - start;
        if (length > 0 && (offset < 0 || offset >= length) && !scroller.contains(document.activeElement)) {
            scroller.scrollTop = start + wrap(offset, length);
        }
    }

    function copyTrack(track) {
        const copy = track.cloneNode(true);
        copy.setAttribute('aria-hidden', 'true');
        copy.querySelectorAll('a').forEach((link) => { link.tabIndex = -1; });
        return copy;
    }

    function fitColumn(column) {
        const { scroller, track } = column;
        const height = track.offsetHeight;
        const repetitions = !motion.matches && cards.length > 1 && height && scroller.clientHeight
            ? Math.ceil(scroller.clientHeight / height) + 1
            : 0;
        const oldOffset = scroller.scrollTop - column.start;
        const oldStart = column.start;
        const oldLength = column.length;

        if (repetitions !== column.repetitions) {
            column.copies.forEach((copy) => copy.remove());
            column.copies = [];
            column.repetitions = repetitions;

            if (repetitions) {
                const before = copyTrack(track);
                const after = Array.from({ length: repetitions }, () => copyTrack(track));
                track.before(before);
                track.after(...after);
                column.copies = [before, ...after];
            }
        }

        column.start = track.offsetTop;
        column.length = repetitions ? track.nextElementSibling.offsetTop - column.start : 0;

        if ((oldStart !== column.start || oldLength !== column.length) && !scroller.contains(document.activeElement)) {
            scroller.scrollTop = column.start + (column.length ? wrap(oldOffset, column.length) : Math.max(0, oldOffset));
        }
    }

    function arrangeColumns(count) {
        columns.forEach(({ track }) => observer.unobserve(track));
        const focused = document.activeElement;
        const restoreFocus = viewport.contains(focused) && focused.matches('a') && !focused.closest('[aria-hidden="true"]');

        columns = Array.from({ length: count }, (_, index) => {
            const scroller = document.createElement('div');
            const track = document.createElement('div');
            const column = { scroller, track, speed: speeds[index], start: 0, length: 0, copies: [], remainder: 0, manualUntil: 0 };

            scroller.className = 'news-cascade-column';
            scroller.tabIndex = 0;
            scroller.setAttribute('role', 'group');
            scroller.setAttribute('aria-label', `Columna ${index + 1} de ${count}`);
            track.className = 'news-cascade-track';
            scroller.append(track);
            scroller.addEventListener('scroll', () => normalize(column), { passive: true });
            scroller.addEventListener('pointerenter', (event) => { column.hovered = event.pointerType !== 'touch'; });
            scroller.addEventListener('pointerleave', () => { column.hovered = false; });
            const delayMotion = () => { column.manualUntil = performance.now() + 1000; };
            scroller.addEventListener('wheel', delayMotion, { passive: true });
            scroller.addEventListener('touchmove', delayMotion, { passive: true });

            return column;
        });

        cards.forEach((card, index) => columns[index % count].track.append(card));
        viewport.style.setProperty('--news-cascade-visible', count);
        viewport.dataset.cascadeReady = '';
        viewport.removeAttribute('tabindex');
        viewport.replaceChildren(...columns.map(({ scroller }) => scroller));
        columns.forEach(({ track }) => observer.observe(track));
        if (restoreFocus) {
            focused.focus();
        }
    }

    function advance(time) {
        const elapsed = previousTime === undefined ? 0 : Math.min(time - previousTime, 50);
        previousTime = time;

        for (const column of columns) {
            const { scroller, length, hovered, manualUntil, speed } = column;
            if (!length || hovered || time < manualUntil || scroller.contains(document.activeElement)) {
                continue;
            }

            column.remainder += elapsed * speed / 1000;
            const pixels = Math.floor(column.remainder);
            if (pixels) {
                scroller.scrollTop += pixels;
                column.remainder -= pixels;
                normalize(column);
            }
        }

        frame = window.requestAnimationFrame(advance);
    }

    function refresh() {
        window.cancelAnimationFrame(frame);
        const available = Number(getComputedStyle(viewport).getPropertyValue('--news-cascade-columns')) || 1;
        const count = Math.min(available, Math.max(1, Math.floor(cards.length / 2)));
        if (count !== columns.length) {
            arrangeColumns(count);
        }

        columns.forEach(fitColumn);
        if (!motion.matches && !menu.open && !document.hidden && columns.some(({ length }) => length > 0)) {
            previousTime = undefined;
            frame = window.requestAnimationFrame(advance);
        }
    }

    menu.addEventListener('toggle', refresh);
    document.addEventListener('visibilitychange', refresh);
    motion.addEventListener('change', refresh);
    observer.observe(viewport);
    refresh();
}

document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('[data-news-carousel]').forEach(initNewsCarousel);
    document.querySelectorAll('[data-news-cascade]').forEach(initNewsCascade);
    document.querySelectorAll('[data-news-delete]').forEach((form) => {
        form.addEventListener('submit', (event) => {
            if (!window.confirm(form.dataset.confirmMessage ?? '¿Eliminar esta noticia?')) {
                event.preventDefault();
            }
        });
    });
});
