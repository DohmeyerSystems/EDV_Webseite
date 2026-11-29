/* Einblend-Animation für alle Elemente mit data-reveal (seitenübergreifend). */
(function () {
        var els = document.querySelectorAll('[data-reveal]:not(.revealed)');
        if (!els.length) return;
        if (!('IntersectionObserver' in window) || window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
            els.forEach(function (el) { el.classList.add('revealed'); });
            return;
        }
        var obs = new IntersectionObserver(function (entries) {
            entries.forEach(function (entry) {
                if (!entry.isIntersecting) return;
                var delay = parseFloat(entry.target.dataset.revealDelay || 0) * 1000;
                setTimeout(function () { entry.target.classList.add('revealed'); }, delay);
                obs.unobserve(entry.target);
            });
        }, { threshold: 0.1, rootMargin: '0px 0px -40px 0px' });
        els.forEach(function (el) { obs.observe(el); });
        // Sicherheitsnetz: nach 3 s alles sichtbar machen, falls ein Element nie ausgelöst wird
        setTimeout(function () { els.forEach(function (el) { el.classList.add('revealed'); }); }, 3000);
    })();
