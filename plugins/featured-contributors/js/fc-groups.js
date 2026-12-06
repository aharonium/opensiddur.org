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
 *   touch     the first tap opens it; a tap on an account follows its link;
 *             a tap elsewhere closes it
 *   keyboard  Enter or Space on the ringed thumbnail opens it and moves to the
 *             first account; Escape, or tabbing out, closes it
 *
 * Once open it stays open, so accounts pushed onto the next row can be
 * reached. It closes on a click or tap anywhere outside its accounts, on
 * Escape, or when another person's thumbnail is opened.
 *
 * Without this script the accounts simply show side by side.
 */
(function () {
    'use strict';

    var HOVER_DELAY = 350; // ms the pointer must rest before a group opens
    var openGroups = [];

    function init(group) {
        var button = group.querySelector('.fc-group-toggle');
        var panel = group.querySelector('.fc-group-members');
        if (!button || !panel) {
            return;
        }
        var hoverTimer = null;

        function isOpen() {
            return group.classList.contains('fc-open');
        }

        function open() {
            clearTimeout(hoverTimer);
            if (isOpen()) {
                return;
            }
            openGroups.slice().forEach(function (g) { g.fcClose(); });
            group.classList.add('fc-open');
            button.setAttribute('aria-expanded', 'true');
            openGroups.push(group);
        }

        function close() {
            clearTimeout(hoverTimer);
            if (!isOpen()) {
                return;
            }
            group.classList.remove('fc-open');
            button.setAttribute('aria-expanded', 'false');
            openGroups = openGroups.filter(function (g) { return g !== group; });
        }
        group.fcClose = close;

        // Mouse: open after the pointer rests on the ringed thumbnail.
        // Leaving does not close it (see above).
        group.addEventListener('pointerenter', function (e) {
            if (e.pointerType === 'mouse' && !isOpen()) {
                clearTimeout(hoverTimer);
                hoverTimer = setTimeout(open, HOVER_DELAY);
            }
        });
        group.addEventListener('pointerleave', function (e) {
            if (e.pointerType === 'mouse') {
                clearTimeout(hoverTimer); // only passing over: don't open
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

    // Escape closes an open group even when focus is not inside it (mouse use).
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') {
            openGroups.slice().forEach(function (g) { g.fcClose(); });
        }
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
