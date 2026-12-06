/**
 * Featured Contributors: grouped thumbnails.
 *
 * A person with several accounts (e.g. "Name" and "Name (translations)") is
 * drawn as one thumbnail with a yellow ring (.fc-group-face) followed by the
 * accounts' own thumbnails (.fc-group-members). This script hides the accounts
 * until the ringed thumbnail is opened; they then take its place in the row,
 * each with the yellow ring, and push the thumbnails after them along:
 *
 *   mouse     opens when the pointer rests on the ringed thumbnail for a
 *             moment (HOVER_DELAY), so passing over the row moves nothing
 *   touch     a tap opens it; a tap on an account follows its link
 *   keyboard  Enter or Space on the ringed thumbnail opens it and moves to the
 *             first account
 *
 * Once opened, a group stays open (until the page is reloaded), so its
 * accounts can be reached however far they were pushed, and opening another
 * group never closes it.
 *
 * Without this script the accounts simply show side by side.
 */
(function () {
    'use strict';

    var HOVER_DELAY = 350; // ms the pointer must rest before a group opens

    function init(group) {
        var button = group.querySelector('.fc-group-toggle');
        var panel = group.querySelector('.fc-group-members');
        if (!button || !panel) {
            return;
        }
        var hoverTimer = null;

        function open() {
            clearTimeout(hoverTimer);
            group.classList.add('fc-open');
            button.setAttribute('aria-expanded', 'true');
        }

        // Mouse: open after the pointer rests on the ringed thumbnail.
        group.addEventListener('pointerenter', function (e) {
            if (e.pointerType === 'mouse' && !group.classList.contains('fc-open')) {
                clearTimeout(hoverTimer);
                hoverTimer = setTimeout(open, HOVER_DELAY);
            }
        });
        group.addEventListener('pointerleave', function (e) {
            if (e.pointerType === 'mouse') {
                clearTimeout(hoverTimer); // only passing over: don't open
            }
        });

        // Touch and keyboard: the ringed thumbnail is a button. Opening hides
        // it, so focus moves on to the first account.
        button.addEventListener('click', function () {
            open();
            var first = panel.querySelector('a[href]');
            if (first) {
                first.focus({ preventScroll: true });
            }
        });

        group.classList.add('fc-ready');

        // If a cache is still serving a stylesheet from before grouped
        // thumbnails, the accounts would show inside the group box, stacked.
        // Fall back to showing them side by side, as without this script.
        if (getComputedStyle(panel).display !== 'none') {
            group.classList.remove('fc-ready');
            group.style.display = 'contents';
            panel.style.display = 'contents';
            var face = group.querySelector('.fc-group-face');
            if (face) {
                face.style.display = 'none';
            }
        }
    }

    function start() {
        Array.prototype.forEach.call(document.querySelectorAll('.fc-group'), init);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', start);
    } else {
        start();
    }
})();
