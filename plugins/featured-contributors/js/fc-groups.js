/**
 * Featured Contributors: grouped thumbnails.
 *
 * A person with several accounts (e.g. "Name" and "Name (translations)") is
 * drawn as one thumbnail with a yellow ring (.fc-group-face) followed by the
 * accounts' own thumbnails (.fc-group-members). This script hides the accounts
 * until the ringed thumbnail is opened; they then take its place in the row,
 * each with the yellow ring, and push the thumbnails after them along:
 *
 *   mouse     opens on hover, closes a moment after the pointer leaves the
 *             accounts (moving across the gaps between them keeps it open)
 *   touch     the first tap opens it; a tap on an account follows its link;
 *             a tap elsewhere closes it
 *   keyboard  Enter or Space on the ringed thumbnail opens it and moves to the
 *             first account; Escape, or tabbing out, closes it
 *
 * Without this script the accounts simply show side by side.
 */
(function () {
    'use strict';

    var openGroups = [];

    function init(group) {
        var button = group.querySelector('.fc-group-toggle');
        var panel = group.querySelector('.fc-group-members');
        if (!button || !panel) {
            return;
        }
        var closeTimer = null;

        function isOpen() {
            return group.classList.contains('fc-open');
        }

        function open() {
            clearTimeout(closeTimer);
            if (isOpen()) {
                return;
            }
            openGroups.slice().forEach(function (g) { g.fcClose(); });
            group.classList.add('fc-open');
            button.setAttribute('aria-expanded', 'true');
            openGroups.push(group);
        }

        function close() {
            clearTimeout(closeTimer);
            if (!isOpen()) {
                return;
            }
            group.classList.remove('fc-open');
            button.setAttribute('aria-expanded', 'false');
            openGroups = openGroups.filter(function (g) { return g !== group; });
        }
        group.fcClose = close;

        // Mouse: hover. The first account opens under the pointer, in the
        // ringed thumbnail's place, so opening does not count as leaving.
        group.addEventListener('pointerenter', function (e) {
            if (e.pointerType === 'mouse') {
                open();
            }
        });
        group.addEventListener('pointerleave', function (e) {
            if (e.pointerType === 'mouse') {
                clearTimeout(closeTimer);
                closeTimer = setTimeout(close, 250);
            }
        });

        // Touch and keyboard: the ringed thumbnail is a button.
        // Opening hides the (focused) button; ignore the focus loss that
        // causes until focus has moved to the first account.
        var moving = false;
        button.addEventListener('click', function () {
            moving = true;
            open();
            var first = panel.querySelector('a[href]');
            if (first) {
                first.focus({ preventScroll: true });
            }
            setTimeout(function () { moving = false; }, 0);
        });

        group.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && isOpen()) {
                close();
                button.focus(); // shown again once closed
            }
        });

        group.addEventListener('focusout', function (e) {
            if (!moving && !group.contains(e.relatedTarget)) {
                close();
            }
        });

        group.classList.add('fc-ready');
    }

    // A tap or click outside any open panel closes it.
    document.addEventListener('pointerdown', function (e) {
        openGroups.slice().forEach(function (g) {
            if (!g.contains(e.target)) {
                g.fcClose();
            }
        });
    });

    function start() {
        Array.prototype.forEach.call(document.querySelectorAll('.fc-group'), init);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', start);
    } else {
        start();
    }
})();
