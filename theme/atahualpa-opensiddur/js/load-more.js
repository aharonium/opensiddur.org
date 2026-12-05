/**
 * "Load more" for opensiddur.org lists of posts. See inc/load-more.php.
 *
 * Hides the pagination under a list. As the reader nears the end of the list,
 * the site's ordinary next page is fetched and its posts appended, each group
 * headed by a note ("Resources 21–40 of 213") that also says when the group
 * reaches a new Gregorian century of source date. If the reader opens a post
 * and comes back, the groups they had loaded are loaded again and the scroll
 * position is restored.
 */
(function () {
    'use strict';

    var list = document.querySelector('.os-loadmore-list');
    var pager = document.querySelector('.os-loadmore-pager');
    if (!list || !pager || !window.fetch || !window.DOMParser) {
        return; // keep the normal page links
    }

    var nextLink = pager.querySelector('a.next');
    if (!nextLink) {
        return; // only one page
    }

    var total = parseInt(list.getAttribute('data-total'), 10) || 0;
    var mode = list.getAttribute('data-mode') || 'auto';
    var showCenturies = list.getAttribute('data-centuries') === '1';
    var nextUrl = nextLink.href;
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
        return ordinal(Math.abs(c)) + ' century ' + (c > 0 ? 'CE' : 'BCE');
    }

    function centuryOfItem(el) {
        var y = parseInt(el.getAttribute('data-src-year'), 10);
        return isNaN(y) ? null : centuryOf(y);
    }

    function posts() {
        return Array.prototype.filter.call(list.children, function (el) {
            return !el.classList.contains('os-loadmore-batch');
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

    // Centuries entered in this group: each change from the one before.
    function newCenturies(items, previous) {
        var entered = [];
        items.forEach(function (el) {
            var c = centuryOfItem(el);
            if (c === null) {
                return;
            }
            if (previous !== null && c !== previous && entered.indexOf(c) === -1) {
                entered.push(c);
            }
            previous = c;
        });
        return entered;
    }

    // "entering the 19th century CE"; "entering the 18th, then the 19th century CE";
    // "from the 10th to the 21st century CE"; "from the 1st century BCE to the 2nd century CE"
    function describeCenturies(entered) {
        var first = entered[0];
        var last = entered[entered.length - 1];
        var sameEra = (first > 0) === (last > 0);
        var era = last > 0 ? ' CE' : ' BCE';
        if (entered.length === 1) {
            return 'entering the ' + centuryLabel(first);
        }
        if (entered.length === 2) {
            return 'entering the ' + (sameEra ? ordinal(Math.abs(first)) : centuryLabel(first)) +
                ', then the ' + centuryLabel(last);
        }
        return 'from the ' + (sameEra ? ordinal(Math.abs(first)) : centuryLabel(first)) +
            ' to the ' + ordinal(Math.abs(last)) + ' century' + era;
    }

    /* ---- Page furniture ----------------------------------------------- */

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

    function showRemaining() {
        var n = posts().length;
        var left = total ? total - n : 0;
        button.textContent = 'Load more' + (total ? ' (' + n + ' of ' + total + ' shown)' : '');
        if (mode === 'auto') {
            status.textContent = left > 0 ? n + ' of ' + total + ' shown · ' + left + ' more below' : '';
        }
    }

    function finish() {
        if (observer) {
            observer.disconnect();
            observer = null;
        }
        button.remove();
        status.textContent = total ? 'All ' + total + ' shown.' : 'All shown.';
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
                var from = posts().length + 1;
                var to = from + items.length - 1;

                // Group note: "Resources 21–40 of 213 · entering the 19th century CE"
                var text = 'Resources ' + from + '–' + to + (total ? ' of ' + total : '');
                if (showCenturies) {
                    var entered = newCenturies(items, lastCentury());
                    if (entered.length) {
                        text += ' · ' + describeCenturies(entered);
                    }
                }
                var note = document.createElement('p');
                note.className = 'os-loadmore-batch';
                note.textContent = text;
                list.appendChild(note);

                items.forEach(function (el) {
                    list.appendChild(el);
                });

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
