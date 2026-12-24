(() => {
    const focusable = 'a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])';

    document.documentElement.classList.add('sg-js-ready');

    document.querySelectorAll('[data-sg-gallery]').forEach((gallery) => {
        const root = gallery.querySelector('.bb-product-gallery');
        const dialog = gallery.querySelector('[data-sg-gallery-dialog]');
        const dialogImage = gallery.querySelector('[data-sg-gallery-dialog-image]');
        const zoom = gallery.querySelector('[data-sg-gallery-zoom]');
        let current = 0;
        let opener = null;

        if (!root) return;

        // Queried on every use: Botble replaces these nodes on variation change.
        const slides = () => [...root.querySelectorAll('.bb-product-gallery-images > a')];
        const thumbs = () => [...root.querySelectorAll('.bb-product-gallery-thumbnails > div')];

        const select = (index) => {
            const items = slides();
            if (!items.length) return;
            current = (index + items.length) % items.length;

            items.forEach((slide, position) => { slide.hidden = position !== current; });
            thumbs().forEach((thumb, position) => {
                const active = position === current;
                thumb.setAttribute('role', 'tab');
                thumb.setAttribute('tabindex', active ? '0' : '-1');
                thumb.setAttribute('aria-selected', String(active));
            });

            const image = items[current].querySelector('img');
            const source = items[current].getAttribute('href');
            if (image && image.getAttribute('src') !== source) {
                image.removeAttribute('srcset');
                image.src = source;
            }
            if (dialogImage) {
                dialogImage.src = source;
                dialogImage.alt = image?.alt ?? '';
            }
        };

        const open = (trigger) => {
            opener = trigger;
            dialog?.showModal();
        };

        root.addEventListener('click', (event) => {
            const thumb = event.target.closest('.bb-product-gallery-thumbnails > div');
            if (thumb) {
                select(thumbs().indexOf(thumb));
                return;
            }

            const slide = event.target.closest('.bb-product-gallery-images > a');
            if (slide) {
                event.preventDefault();
                open(slide);
            }
        });

        root.addEventListener('keydown', (event) => {
            const thumb = event.target.closest('.bb-product-gallery-thumbnails > div');
            if (!thumb) return;

            const offsets = { ArrowRight: 1, ArrowDown: 1, ArrowLeft: -1, ArrowUp: -1, Enter: 0, ' ': 0 };
            if (!(event.key in offsets)) return;

            event.preventDefault();
            select(thumbs().indexOf(thumb) + offsets[event.key]);
            thumbs()[current]?.focus();
        });

        zoom?.addEventListener('click', () => open(zoom));
        gallery.querySelector('[data-sg-gallery-dialog-close]')?.addEventListener('click', () => dialog?.close());
        dialog?.addEventListener('close', () => opener?.focus());

        // childList only: select() changes attributes, so it cannot retrigger this.
        new MutationObserver(() => select(0)).observe(root, { childList: true, subtree: true });

        select(0);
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
