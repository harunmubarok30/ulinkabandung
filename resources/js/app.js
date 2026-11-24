import Alpine from 'alpinejs';
import { initHomeMap, initPinPicker, initPlacesMap } from './map';
import { placePage, reviewForm } from './place';
import { placeEditor, submissionForm } from './editor';
import { initDragScroll } from './drag-scroll';
import { initShrinkInputs } from './image-shrink';
import { initLoader } from './loader';
import { preferencePopup } from './preferences';
import { kabarFeed, kabarPost, postComposer, reportDialog, toaster } from './kabar';
import { nearMe } from './nearby';
import { initPasswordToggles } from './password-toggle';

window.Alpine = Alpine;
Alpine.data('placePage', placePage);
Alpine.data('reviewForm', reviewForm);
Alpine.data('placeEditor', placeEditor);
Alpine.data('submissionForm', submissionForm);
Alpine.data('nearMe', nearMe);
Alpine.data('preferencePopup', preferencePopup);
Alpine.data('kabarPost', kabarPost);
Alpine.data('kabarFeed', kabarFeed);
Alpine.data('postComposer', postComposer);
Alpine.data('reportDialog', reportDialog);
Alpine.data('toaster', toaster);
Alpine.start();
initLoader();

document.addEventListener('DOMContentLoaded', () => {
    initPasswordToggles();
    initDragScroll();
    initShrinkInputs();

    const el = document.getElementById('map');
    if (el) {
        initPlacesMap(el);
    }

    const pin = document.getElementById('pin-map');
    if (pin) {
        initPinPicker(pin);
    }

    // Peta beranda dimuat saat hampir terlihat, supaya kunjungan yang tidak menggulir tidak mengunduh titik dan tile.
    const home = document.getElementById('home-map');
    if (home) {
        if ('IntersectionObserver' in window) {
            const observer = new IntersectionObserver((entries) => {
                if (entries.some((entry) => entry.isIntersecting)) {
                    observer.disconnect();
                    initHomeMap(home);
                }
            }, { rootMargin: '300px' });
            observer.observe(home);
        } else {
            initHomeMap(home);
        }
    }
});
