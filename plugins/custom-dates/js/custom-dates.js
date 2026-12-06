/**
 * Custom Dates: "and N more contributors" reveals the held-back thumbnails in
 * place (in their alphabetical positions) instead of reloading the page.
 * Without this script the link reloads the page with ?contributors=all.
 */
(function () {
    'use strict';

    document.addEventListener('click', function (e) {
        var link = e.target.closest ? e.target.closest('.cdates-show-all') : null;
        if (!link) {
            return;
        }
        var container = document.getElementById(link.getAttribute('data-target'));
        if (!container) {
            return;
        }
        e.preventDefault();
        container.classList.add('fc-show-all');
        var line = link.closest('.cdates-more');
        if (line) {
            line.parentNode.removeChild(line);
        }
    });
})();
