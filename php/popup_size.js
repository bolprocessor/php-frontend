// 2026-12-14 Standalone application on Windows (BolProcessor.exe): the windows opened by window.open() with a size
// (produce.php, settings.php, ai_agent.php...) opened maximized in the application window of Edge or Chrome.
// window.open() is wrapped to record the size asked for each window name, and a window opened so, if larger,
// is given that size once (not again after a reload, so that a window enlarged by the user stays so).
// Loaded by _header.php and produce.php only when BOLPROCESSOR_STANDALONE is set.
(function () {
    var KEY = "bp_popup_sizes";
    function load() {
        try { return JSON.parse(localStorage.getItem(KEY)) || {}; }
        catch (e) { return {}; }
    }
    function parse(features) {
        var r = {};
        String(features || "").split(",").forEach(function (p) {
            var kv = p.split("=");
            if (kv.length == 2) r[kv[0].trim().toLowerCase()] = parseInt(kv[1], 10);
        });
        return r;
    }
    // width and height of window.open() are those of the page, resizeTo() sets those of the window
    function fit(win, s) {
        try {
            if (!win || win.closed || !win.innerWidth) return false;
            if (win.innerWidth <= s.w + 60 && win.innerHeight <= s.h + 60) return true;
            win.resizeTo(s.w + 16, s.h + 48);
            win.moveTo(isNaN(s.l) ? 100 : s.l, isNaN(s.t) ? 50 : s.t);
            return win.innerWidth <= s.w + 60;
        }
        catch (e) { return false; }
    }
    // Reserved targets only: names made from file names start with "_" too (window_name() of "-gr.NAME")
    function named(n) {
        return n && ["_self", "_blank", "_parent", "_top"].indexOf(String(n).toLowerCase()) < 0;
    }
    var original = window.open;
    window.open = function (url, name, features) {
        var win = original.apply(window, arguments);
        var f = parse(features);
        if (named(name) && f.width > 0 && f.height > 0) {
            var s = { w: f.width, h: f.height, l: f.left, t: f.top };
            var sizes = load();
            sizes[name] = s;
            try { localStorage.setItem(KEY, JSON.stringify(sizes)); } catch (e) {}
            var tries = 0;
            var timer = setInterval(function () {
                if (fit(win, s) || ++tries > 40) clearInterval(timer);
            }, 150);
        }
        return win;
    };
    // In the window opened: its own size, once
    if (window.opener && named(window.name)) {
        var s = load()[window.name];
        var done = false;
        try { done = sessionStorage.getItem("bp_popup_fitted_" + window.name) == "1"; } catch (e) {}
        if (s && !done) {
            var go = function () {
                if (done) return;
                if (fit(window, s)) {
                    done = true;
                    try { sessionStorage.setItem("bp_popup_fitted_" + window.name, "1"); } catch (e) {}
                }
            };
            // produce.php is still loading while the console runs: try again until the size is right, for 6 s at most
            var tries = 0;
            var timer = setInterval(function () {
                go();
                if (++tries > 30) clearInterval(timer);
            }, 200);
            go();
            document.addEventListener("DOMContentLoaded", go);
            window.addEventListener("load", go);
        }
    }
})();
