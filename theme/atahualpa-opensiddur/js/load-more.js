/**
 * "Load more" for opensiddur.org lists of posts. See inc/load-more.php.
 *
 * Replaces the pagination under a list with a button. Each click fetches the
 * site's ordinary next page and appends its posts. If the reader opens a post
 * and comes back, the pages they had loaded are loaded again and the scroll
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
    var mode = list.getAttribute('data-mode') || 'button';
    var nextUrl = nextLink.href;
    var pagesLoaded = 1;
    var loading = false;
    var observer = null;
    var storageKey = 'os-loadmore:' + location.pathname + location.search;

    // Build the button and a status line for screen readers.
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
    updateLabel();

    function shown() {
        return list.children.length;
    }

    function updateLabel() {
        var countText = total ? ' (' + shown() + ' of ' + total + ' shown)' : '';
        button.textContent = 'Load more' + countText;
    }

    function finish() {
        if (observer) {
            observer.disconnect();
        }
        button.remove();
        status.textContent = total ? 'All ' + total + ' shown.' : 'All shown.';
    }

    function fail() {
        loading = false;
        button.disabled = false;
        button.removeAttribute('aria-busy');
        updateLabel();
        if (observer) {
            observer.disconnect();
            observer = null;
        }
        status.textContent = 'Could not load more. You can use the page links instead.';
        // Fall back to the plain page links.
        pager.hidden = false;
    }

    // Fetches the next page and appends its posts. Resolves to true if more remain.
    function loadNext(moveFocus) {
        if (loading || !nextUrl) {
            return Promise.resolve(false);
        }
        loading = true;
        button.disabled = true;
        button.setAttribute('aria-busy', 'true');
        button.textContent = 'Loading…';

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
                var first = null;
                while (newList.firstChild) {
                    var node = newList.firstChild;
                    if (!first && node.nodeType === 1) {
                        first = node;
                    }
                    list.appendChild(node);
                }
                var newNext = doc.querySelector('.os-loadmore-pager a.next');
                nextUrl = newNext ? newNext.href : null;
                pagesLoaded++;
                loading = false;
                button.disabled = false;
                button.removeAttribute('aria-busy');

                // Keyboard and screen-reader users continue from the first new post.
                if (moveFocus && first) {
                    var target = first.querySelector('a[href]') || first;
                    if (target === first) {
                        first.setAttribute('tabindex', '-1');
                    }
                    target.focus({ preventScroll: true });
                }

                if (!nextUrl) {
                    finish();
                    return false;
                }
                updateLabel();
                status.textContent = '';
                return true;
            })
            .catch(fail);
    }

    function startAuto() {
        if (mode !== 'auto' || observer || !('IntersectionObserver' in window)) {
            return;
        }
        observer = new IntersectionObserver(function (entries) {
            if (entries[0].isIntersecting) {
                loadNext(false);
            }
        }, { rootMargin: '600px 0px' });
        observer.observe(box);
    }

    button.addEventListener('click', function () {
        loadNext(true).then(function (more) {
            if (more) {
                startAuto();
            }
        });
    });

    // Remember how far the reader got, for when they come back.
    window.addEventListener('pagehide', function () {
        try {
            if (pagesLoaded > 1) {
                sessionStorage.setItem(storageKey, JSON.stringify({ pages: pagesLoaded, y: window.scrollY }));
            } else {
                sessionStorage.removeItem(storageKey);
            }
        } catch (e) { /* storage unavailable */ }
    });

    // Coming back with Back/Forward: load the same pages again, then scroll.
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
                if (nextUrl) {
                    startAuto();
                }
                return;
            }
            loadNext(false).then(function (more) {
                if (more !== undefined) {
                    restore();
                }
            });
        };
        restore();
    }
})();
