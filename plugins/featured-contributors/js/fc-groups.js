/**
 * Featured Contributors: grouped thumbnails.
 *
 * A person with several accounts (e.g. "Name" and "Name (translations)") is
 * drawn as one thumbnail with a yellow ring (.fc-group-face) followed by the
 * accounts' own thumbnails (.fc-group-members). This script turns the accounts
 * into a panel that opens over the ringed thumbnail:
 *
 *   mouse     opens on hover, closes a moment after the pointer leaves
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

    function pageBackground(el) {
        for (; el && el.nodeType === 1; el = el.parentElement) {
            var bg = getComputedStyle(el).backgroundColor;
            if (bg && bg !== 'transparent' && !/rgba\(\s*0,\s*0,\s*0,\s*0\s*\)/.test(bg)) {
                return bg;
            }
        }
        return '#fff';
    }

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

        function place() {
            var container = group.closest('.featured-contributors-container') || group.parentElement;
            var box = container.getBoundingClientRect();
            group.classList.remove('fc-align-right');
            panel.style.maxWidth = Math.max(box.width, 0) + 'px';
            if (panel.getBoundingClientRect().right > box.right + 1) {
                group.classList.add('fc-align-right');
            }
        }

        function open() {
            clearTimeout(closeTimer);
            if (isOpen()) {
                return;
            }
            openGroups.slice().forEach(function (g) { g.fcClose(); });
            panel.style.backgroundColor = pageBackground(group.parentElement); // follows dark mode
            group.classList.add('fc-open');
            button.setAttribute('aria-expanded', 'true');
            place();
            openGroups.push(group);
        }

        function close() {
            clearTimeout(closeTimer);
            if (!isOpen()) {
                return;
            }
            group.classList.remove('fc-open', 'fc-align-right');
            button.setAttribute('aria-expanded', 'false');
            openGroups = openGroups.filter(function (g) { return g !== group; });
        }
        group.fcClose = close;

        // Mouse: hover. The panel is inside the group, so moving from the
        // ringed thumbnail onto the panel does not count as leaving.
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
        button.addEventListener('click', function () {
            if (isOpen()) {
                close();
                return;
            }
            open();
            var first = panel.querySelector('a[href]');
            if (first) {
                first.focus({ preventScroll: true });
            }
        });

        group.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && isOpen()) {
                close();
                button.focus();
            }
        });

        group.addEventListener('focusout', function (e) {
            if (!group.contains(e.relatedTarget)) {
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

    window.addEventListener('resize', function () {
        openGroups.slice().forEach(function (g) { g.fcClose(); });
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
