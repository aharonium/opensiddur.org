/**
 * "Load more" for opensiddur.org lists of posts. See inc/load-more.php.
 *
 * Hides the pagination under a list. As the reader nears the end of the list,
 * the site's ordinary next page is fetched and its posts appended, each group
 * headed by a note ("Resources 21–40 of 213") that fades as it scrolls up.
 * On lists in source-date order, a heading ("19th century CE") marks each
 * post that begins a new Gregorian century. If the reader opens a post
 * and comes back, the groups they had loaded are loaded again and the scroll
 * position is restored.
 */
(function () {
    'use strict';

    var list = document.querySelector('.os-loadmore-list');
    if (!list) {
        return;
    }
    var showCenturies = list.getAttribute('data-centuries') === '1';

    // Century headings go on every list in source-date order, even one page
    // long; the loader below only starts if there is a next page.
    var pager = document.querySelector('.os-loadmore-pager');
    var nextLink = pager && pager.querySelector('a.next');

    var total = parseInt(list.getAttribute('data-total'), 10) || 0;
    var offset = parseInt(list.getAttribute('data-offset'), 10) || 0; // posts on earlier pages
    var mode = list.getAttribute('data-mode') || 'auto';
    var nextUrl = nextLink ? nextLink.href : null;
    var pagesLoaded = 1;
    var loading = false;
    var observer = null;
    var storageKey = 'os-loadmore:' + location.pathname + location.search;

    if (!('IntersectionObserver' in window)) {
        mode = 'button';
    }

    /* ---- Gregorian centuries ------------------------------------------ */

    function ordinal(n) {
        var s = ['th', 'st', 'nd', 'rd'];
        var v = n % 100;
        return n + (s[(v - 20) % 10] || s[v] || s[0]);
    }

    // Signed century, with negative years read as BCE (as the date-range
    // filter does): 19 for 1801–1900 CE, -1 for 100–1 BCE, -5 for 500–401 BCE.
    function centuryOf(year) {
        return year > 0 ? Math.ceil(year / 100) : -Math.max(1, Math.ceil(-year / 100));
    }

    function centuryLabel(c) {
        if (c === 'none') {
            return 'Date unknown';
        }
        return ordinal(Math.abs(c)) + ' century ' + (c > 0 ? 'CE' : 'BCE');
    }

    // A post's century, 'none' for a post marked as having no source date
    // (listed last on date and author pages sorted by source date), or null.
    function centuryOfItem(el) {
        if (el.getAttribute('data-src-year') === 'none') {
            return 'none';
        }
        var y = parseInt(el.getAttribute('data-src-year'), 10);
        return isNaN(y) ? null : centuryOf(y);
    }

    function posts() {
        return Array.prototype.filter.call(list.children, function (el) {
            return !isMarker(el);
        });
    }

    // Century of the last dated post already in the list.
    function lastCentury() {
        var items = posts();
        for (var i = items.length - 1; i >= 0; i--) {
            var c = centuryOfItem(items[i]);
            if (c !== null) {
                return c;
            }
        }
        return null;
    }

    function isMarker(el) {
        return el.classList.contains('os-loadmore-batch') || el.classList.contains('os-loadmore-century');
    }

    // Puts a century heading before each post (of items) whose century differs
    // from the last dated post before it. previous: century before the first.
    function markCenturies(items, previous) {
        items.forEach(function (el) {
            var c = centuryOfItem(el);
            if (c === null) {
                return;
            }
            if (previous !== null && c !== previous) {
                var heading = document.createElement('div');
                heading.className = 'os-loadmore-century';
                heading.setAttribute('role', 'heading');
                heading.setAttribute('aria-level', '2');
                heading.textContent = centuryLabel(c);
                el.parentNode.insertBefore(heading, el);
            }
            previous = c;
        });
    }

    /* ---- Group notes fade as they scroll up --------------------------- */

    // Bold and full color while in the lower part of the window; normal
    // weight and gray by 30% from the top; gone by the time it leaves.
    var fadeQueued = false;
    function updateNotes() {
        fadeQueued = false;
        var vh = window.innerHeight || document.documentElement.clientHeight;
        var notes = list.querySelectorAll('.os-loadmore-batch');
        for (var i = 0; i < notes.length; i++) {
            var top = notes[i].getBoundingClientRect().top;
            var soften = Math.min(1, Math.max(0, (0.6 * vh - top) / (0.3 * vh)));
            var vanish = Math.min(1, Math.max(0, (0.3 * vh - top) / (0.3 * vh)));
            notes[i].style.setProperty('--os-soften', soften.toFixed(3));
            notes[i].style.setProperty('--os-vanish', vanish.toFixed(3));
        }
    }
    function queueNotes() {
        if (!fadeQueued) {
            fadeQueued = true;
            (window.requestAnimationFrame || setTimeout)(updateNotes);
        }
    }
    window.addEventListener('scroll', queueNotes, { passive: true });
    window.addEventListener('resize', queueNotes);

    /* ---- Page furniture ----------------------------------------------- */

    if (showCenturies) {
        markCenturies(posts(), null);
    }
    if (!pager || !nextLink || !window.fetch || !window.DOMParser) {
        return; // one page only, or keep the normal page links
    }

    var box = document.createElement('div');
    box.className = 'os-loadmore';
    var button = document.createElement('button');
    button.type = 'button';
    button.className = 'os-loadmore-button';
    var status = document.createElement('p');
    status.className = 'os-loadmore-status';
    status.setAttribute('role', 'status');
    status.setAttribute('aria-live', 'polite');
    box.appendChild(button);
    box.appendChild(status);

    pager.hidden = true;
    pager.parentNode.insertBefore(box, pager);
    if (mode === 'auto') {
        button.hidden = true;
    }
    showRemaining();

    // "1–40 of 213 shown" (or "41–80 of 213" for a visitor who began on page 3)
    function shownText() {
        var last = offset + posts().length;
        return (offset ? (offset + 1) + '–' + last : last) + ' of ' + total + ' shown';
    }

    function showRemaining() {
        var left = total ? total - offset - posts().length : 0;
        button.textContent = 'Load more' + (total ? ' (' + shownText() + ')' : '');
        if (mode === 'auto') {
            status.textContent = left > 0 ? shownText() + ' · ' + left + ' more below' : '';
        }
    }

    function finish() {
        if (observer) {
            observer.disconnect();
            observer = null;
        }
        button.remove();
        if (!total) {
            status.textContent = 'All shown.';
        } else if (offset) {
            status.textContent = 'End of the list: ' + shownText() + '.';
        } else {
            status.textContent = 'All ' + total + ' shown.';
        }
    }

    function fail() {
        loading = false;
        mode = 'button'; // stop retrying by itself
        button.hidden = false;
        button.disabled = false;
        button.removeAttribute('aria-busy');
        if (observer) {
            observer.disconnect();
            observer = null;
        }
        showRemaining();
        status.textContent = 'Could not load more. Try again, or use the page links.';
        pager.hidden = false;
    }

    /* ---- Loading ------------------------------------------------------ */

    // Fetches the next page and appends its posts. Resolves to true if more
    // remain, false at the end, undefined on failure.
    function loadNext(moveFocus) {
        if (loading || !nextUrl) {
            return Promise.resolve(false);
        }
        loading = true;
        button.disabled = true;
        button.setAttribute('aria-busy', 'true');
        button.textContent = 'Loading…';
        if (mode === 'auto') {
            status.textContent = 'Loading…';
        }

        return fetch(nextUrl, { credentials: 'same-origin' })
            .then(function (response) {
                if (!response.ok) {
                    throw new Error('HTTP ' + response.status);
                }
                return response.text();
            })
            .then(function (html) {
                var doc = new DOMParser().parseFromString(html, 'text/html');
                var newList = doc.querySelector('.os-loadmore-list');
                if (!newList) {
                    throw new Error('No list on next page');
                }
                var items = Array.prototype.slice.call(newList.children);
                var from = offset + posts().length + 1;
                var to = from + items.length - 1;

                var previous = showCenturies ? lastCentury() : null;

                var note = document.createElement('div');
                note.className = 'os-loadmore-batch';
                note.textContent = 'Resources ' + from + '–' + to + (total ? ' of ' + total : '');
                list.appendChild(note);

                items.forEach(function (el) {
                    list.appendChild(el);
                });
                if (showCenturies) {
                    markCenturies(items, previous);
                }
                queueNotes();

                var newNext = doc.querySelector('.os-loadmore-pager a.next');
                nextUrl = newNext ? newNext.href : null;
                pagesLoaded++;
                loading = false;
                button.disabled = false;
                button.removeAttribute('aria-busy');

                // After a button press, keyboard and screen-reader users
                // continue from the first new post.
                if (moveFocus && items[0]) {
                    var target = items[0].querySelector('a[href]');
                    if (!target) {
                        target = items[0];
                        target.setAttribute('tabindex', '-1');
                    }
                    target.focus({ preventScroll: true });
                }

                if (!nextUrl) {
                    finish();
                    return false;
                }
                showRemaining();
                if (mode !== 'auto') {
                    status.textContent = '';
                }
                // Re-check: if the new posts didn't fill the screen, load again.
                if (observer) {
                    observer.unobserve(box);
                    observer.observe(box);
                }
                return true;
            })
            .catch(fail);
    }

    function startAuto() {
        if (mode !== 'auto' || observer || !nextUrl) {
            return;
        }
        observer = new IntersectionObserver(function (entries) {
            if (entries[0].isIntersecting) {
                loadNext(false);
            }
        }, { rootMargin: '0px 0px 800px 0px' });
        observer.observe(box);
    }

    button.addEventListener('click', function () {
        loadNext(true);
    });

    /* ---- Coming back with Back/Forward -------------------------------- */

    window.addEventListener('pagehide', function () {
        try {
            if (pagesLoaded > 1) {
                sessionStorage.setItem(storageKey, JSON.stringify({ pages: pagesLoaded, y: window.scrollY }));
            } else {
                sessionStorage.removeItem(storageKey);
            }
        } catch (e) { /* storage unavailable */ }
    });

    var saved = null;
    try {
        var nav = performance.getEntriesByType && performance.getEntriesByType('navigation')[0];
        if (nav && nav.type === 'back_forward') {
            saved = JSON.parse(sessionStorage.getItem(storageKey) || 'null');
        }
    } catch (e) { saved = null; }

    if (saved && saved.pages > 1) {
        if ('scrollRestoration' in history) {
            history.scrollRestoration = 'manual';
        }
        var restore = function () {
            if (pagesLoaded >= saved.pages || !nextUrl) {
                window.scrollTo(0, saved.y || 0);
                startAuto();
                return;
            }
            loadNext(false).then(function (more) {
                if (more !== undefined) {
                    restore();
                }
            });
        };
        restore();
    } else {
        startAuto();
    }
})();
