// 2026-12-15 Standalone application on Windows (BolProcessor.exe) and, since 2026-12-16, on Linux (linux-standalone/): the tabs open when the application is quit are opened
// again at the next start, as web browsers do. Edge's own session restore is not used: it would also open the performance
// windows again (produce.php would play again), and pages displayed after a form (e.g. SAVE) would ask to send it again.
// Each page of the list below, when it is in a tab, tells open_tabs.php when it opens and when it closes;
// BolProcessor.exe reads the result at the next start (windows-standalone/launcher/open_tabs.h).
// Loaded by _header.php only when BOLPROCESSOR_STANDALONE is "windows" or "linux" (the application for MacOS does it itself).
(function () {
    // Pages whose address is enough to display them again, with the only parameter kept
    var PAGES = { index: "path", grammar: "file", data: "file", tonality: "file", csound: "file", supercollider: "file",
        csorchestra: "file", scsynthdef: "file", objects: "file", oscresource: "file", timebase: "file", script: "file",
        glossary: "file", interaction: "file", lights: "file", alphabet: "file" };
    if (window.top !== window || !navigator.sendBeacon) return;
    if (window.toolbar && !window.toolbar.visible) return; // a small window opened by window.open() with a size
    var page = (location.pathname.match(/\/php\/([a-z]+)\.php$/) || [])[1];
    if (!page || !PAGES.hasOwnProperty(page)) return;
    var value = new URLSearchParams(location.search).get(PAGES[page]);
    if (!value && page != "index") return;
    var url = "/php/" + page + ".php" + (value ? "?" + PAGES[page] + "=" + encodeURIComponent(value) : "");
    function random() { return Math.random().toString(36).slice(2, 12); }
    // The tab: a page opened later in the same tab replaces this one. Its number begins with the date, for the order of tabs.
    var tab = null;
    try { tab = sessionStorage.getItem("bp_tab"); } catch (e) {}
    if (!tab) {
        tab = Math.round(performance.timeOrigin) + "-" + random();
        try { sessionStorage.setItem("bp_tab", tab); } catch (e) {}
    }
    var id = null;
    function send(what) {
        var d = new URLSearchParams();
        d.set("what", what);
        d.set("id", id);
        if (what == "open") { d.set("tab", tab); d.set("url", url); }
        navigator.sendBeacon("open_tabs.php", d);
    }
    function opened() { id = Date.now() + "-" + random(); send("open"); }
    opened();
    window.addEventListener("pagehide", function () { send("close"); });
    window.addEventListener("pageshow", function (e) { if (e.persisted) opened(); }); // BACK button
})();
