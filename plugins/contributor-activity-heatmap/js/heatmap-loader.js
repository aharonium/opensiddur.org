(function() {
    // The drawing script's address, with its version for cache busting, comes
    // from the shortcode's data-script-url. (Falls back to the folder of this
    // script, which only works when this file is not combined by a minifier.)
    const holder = document.querySelector('.contributor-activity-heatmap[data-script-url]');
    const fallback = document.currentScript && document.currentScript.src
        ? document.currentScript.src.replace(/\/[^\/]+$/, '/') + 'heatmap-multi.js'
        : '';
    const src = holder ? holder.getAttribute('data-script-url') : fallback;
    if (!src) {
        return;
    }

    const script = document.createElement('script');
    script.type = 'text/javascript';
    script.src = src;
    script.onload = function () {
        if (typeof renderHeatmap === 'function') {
            renderHeatmap(); // trigger once script is loaded
        } else {
            console.warn('renderHeatmap is not defined');
        }
    };
    document.head.appendChild(script);
})();
