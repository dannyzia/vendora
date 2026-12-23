(() => {
    const focusable = 'a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])';

    document.documentElement.classList.add('sg-js-ready');

    document.querySelectorAll('[data-sg-gallery]').forEach((gallery) => {
        const image = gallery.querySelector('[data-sg-gallery-image]');
        const dialog = gallery.querySelector('[data-sg-gallery-dialog]');
        const dialogImage = gallery.querySelector('[data-sg-gallery-dialog-image]');
        const thumbs = [...gallery.querySelectorAll('[data-sg-gallery-thumb]')];
        let opener = null;

        const select = (thumb) => {
            image.src = thumb.dataset.image;
            image.alt = thumb.dataset.alt;
            dialogImage.src = thumb.dataset.image;
            dialogImage.alt = thumb.dataset.alt;
            thumbs.forEach((item) => item.setAttribute('aria-selected', String(item === thumb)));
        };

        thumbs.forEach((thumb, index) => {
            thumb.addEventListener('click', () => select(thumb));
            thumb.addEventListener('keydown', (event) => {
                if (!['ArrowDown', 'ArrowRight', 'ArrowUp', 'ArrowLeft'].includes(event.key)) return;
                event.preventDefault();
                const offset = ['ArrowDown', 'ArrowRight'].includes(event.key) ? 1 : -1;
                const next = thumbs[(index + offset + thumbs.length) % thumbs.length];
                next.focus();
                select(next);
            });
        });

        gallery.querySelector('[data-sg-gallery-zoom]')?.addEventListener('click', (event) => {
            opener = event.currentTarget;
            dialog?.showModal();
        });
        gallery.querySelector('[data-sg-gallery-dialog-close]')?.addEventListener('click', () => dialog?.close());
        dialog?.addEventListener('close', () => opener?.focus());
    });

    const sheet = document.querySelector('#sg-filter-sheet');
    let sheetOpener = null;
    document.querySelectorAll('[data-sg-sheet-open]').forEach((button) => button.addEventListener('click', () => {
        sheetOpener = button;
        sheet?.showModal();
        sheet?.querySelector(focusable)?.focus();
    }));
    document.querySelectorAll('[data-sg-sheet-close]').forEach((button) => button.addEventListener('click', () => sheet?.close()));
    sheet?.addEventListener('close', () => sheetOpener?.focus());
    sheet?.addEventListener('keydown', (event) => {
        if (event.key !== 'Tab') return;
        const nodes = [...sheet.querySelectorAll(focusable)];
        if (!nodes.length) return;
        if (event.shiftKey && document.activeElement === nodes[0]) { event.preventDefault(); nodes.at(-1).focus(); }
        if (!event.shiftKey && document.activeElement === nodes.at(-1)) { event.preventDefault(); nodes[0].focus(); }
    });

    const buyBar = document.querySelector('[data-sg-mobile-buy-bar]');
    const buyButton = document.querySelector('[data-bb-toggle="add-to-cart-in-form"]');
    if (buyBar && buyButton && 'IntersectionObserver' in window) {
        const observer = new IntersectionObserver(([entry]) => { buyBar.hidden = entry.isIntersecting; }, { threshold: 0.1 });
        observer.observe(buyButton);
        buyBar.querySelector('[data-sg-buy-submit]')?.addEventListener('click', () => buyButton.click());
    }
})();
