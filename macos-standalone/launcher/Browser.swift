/*  Browser.swift
    Windows and tabs of BolProcessor.app: one WKWebView (the web engine of MacOS) per tab or popup window.
    Copyright (c) 2026 by Bernard Bel and contributors
    Part of the Bol Processor (https://bolprocessor.org), BSD licence (License.txt at the root of the distribution).
    2026-12-15 - by Claude
*/
import Cocoa
import WebKit

final class Browser: NSObject {
    let base: URL, www: String, stateFile: String
    private(set) var pages: [PageController] = []
    private var beforeClosing: [SavedWindow] = [], closingSince = Date.distantPast
    /// Last states recorded. When a window is about to close, MacOS has already taken it out of its group of tabs,
    /// so the state before the closing is one recorded a little earlier.
    private var known: [(date: Date, windows: [SavedWindow])] = []
    private var leaving: [WKWebView] = []       // pages of closed windows, kept until they are ended
    private var frozen = true                  // nothing is written before the tabs are opened again, nor once quitting

    init(port: Int, root: String) {
        base = URL(string: "http://127.0.0.1:\(port)")!
        www = root + "/www"
        stateFile = root + "/tmp/open_tabs.json"
    }

    var home: URL { URL(string: "/php/index.php", relativeTo: base)!.absoluteURL }
    func isLocal(_ url: URL) -> Bool {
        if ["about", "blob", "data", "javascript"].contains(url.scheme ?? "") { return true }
        return url.scheme == "http" && (url.host == "127.0.0.1" || url.host == "localhost") && url.port == base.port
    }

    // MARK: windows

    static func configuration() -> WKWebViewConfiguration {
        let c = WKWebViewConfiguration()
        c.preferences.javaScriptCanOpenWindowsAutomatically = true
        c.preferences.setValue(true, forKey: "developerExtrasEnabled")       // "Inspect Element", as in web browsers
        c.mediaTypesRequiringUserActionForPlayback = []
        // A performance goes on when its window is hidden: its page polls the console
        if #available(macOS 14.0, *) { c.preferences.inactiveSchedulingPolicy = .none }
        return c
    }

    private func defaultFrame() -> NSRect {
        let screen = (NSScreen.main ?? NSScreen.screens.first)?.visibleFrame ?? NSRect(x: 0, y: 0, width: 1280, height: 800)
        let w = min(1500, screen.width - 60), h = min(900, screen.height - 40)
        return NSRect(x: screen.midX - w / 2, y: screen.midY - h / 2, width: w, height: h)
    }

    /// Last main window used, where new tabs go
    var mainPage: PageController? {
        for w in NSApp.orderedWindows {
            if let p = w.windowController as? PageController, !p.isPopup, pages.contains(p) { return p }
        }
        return pages.last(where: { !$0.isPopup })
    }

    /// A tab after the tab `after`, or a window if it is nil
    @discardableResult
    func open(_ url: URL?, configuration: WKWebViewConfiguration? = nil, after: PageController?, frame: NSRect? = nil, select: Bool = true) -> PageController {
        let page = PageController(browser: self, configuration: configuration ?? Browser.configuration(), popup: false,
                                  frame: after?.window?.frame ?? frame ?? cascade(defaultFrame()))
        pages.append(page)
        if let old = after?.window, let new = page.window { old.addTabbedWindow(new, ordered: .above) }
        if select || after == nil { page.window?.makeKeyAndOrderFront(nil) }
        if let url = url { page.load(url) }
        return page
    }

    private func cascade(_ frame: NSRect) -> NSRect {
        guard let front = mainPage?.window?.frame else { return frame }
        return NSRect(x: front.minX + 24, y: front.minY - 24, width: front.width, height: front.height)
    }

    /// A small window opened by window.open() with a size
    func openPopup(configuration: WKWebViewConfiguration, features: WKWindowFeatures, from: PageController) -> PageController {
        let screen = (from.window?.screen ?? NSScreen.main)?.visibleFrame ?? NSRect(x: 0, y: 0, width: 1280, height: 800)
        let size = NSSize(width: features.width.map { CGFloat(truncating: $0) } ?? 800, height: features.height.map { CGFloat(truncating: $0) } ?? 800)
        var r = NSWindow.frameRect(forContentRect: NSRect(origin: .zero, size: size), styleMask: PageController.style)
        r.size.width = min(max(r.width, 200), screen.width)
        r.size.height = min(max(r.height, 120), screen.height)
        let left = features.x.map { CGFloat(truncating: $0) } ?? 100, top = features.y.map { CGFloat(truncating: $0) } ?? 50
        r.origin.x = min(max(screen.minX + left, screen.minX), screen.maxX - r.width)
        r.origin.y = min(max(screen.maxY - top - r.height, screen.minY), screen.maxY - r.height)
        let page = PageController(browser: self, configuration: configuration, popup: true, frame: r)
        pages.append(page)
        page.window?.makeKeyAndOrderFront(nil)
        return page
    }

    // MARK: tabs of the next start

    func restore() {
        for saved in OpenTabs.read(stateFile, www: www) {
            let frame = NSRect(x: saved.x, y: saved.y, width: saved.width, height: saved.height)
            let visible = saved.width >= 300 && saved.height >= 200 && NSScreen.screens.contains { $0.visibleFrame.intersection(frame).width > 200 && $0.visibleFrame.intersection(frame).height > 100 }
            var opened: [PageController] = []
            for tab in saved.tabs {
                let page = open(URL(string: tab.url, relativeTo: base)!.absoluteURL, after: opened.last, frame: visible ? frame : nil, select: false)
                page.address = tab.url                // before the page is displayed: the application may quit meanwhile
                opened.append(page)
            }
            opened[saved.selected].window?.makeKeyAndOrderFront(nil)
        }
        if pages.isEmpty { open(home, after: nil) }
        frozen = false
        save()
    }

    private func state() -> [SavedWindow] {
        var done = Set<ObjectIdentifier>(), result: [SavedWindow] = []
        for page in pages where !page.isPopup {
            guard let window = page.window, !done.contains(ObjectIdentifier(window)) else { continue }
            let group = window.tabGroup?.windows ?? [window]
            group.forEach { done.insert(ObjectIdentifier($0)) }
            let members = group.compactMap { $0.windowController as? PageController }.filter { $0.address != nil && pages.contains($0) }
            if members.isEmpty { continue }
            let selected = window.tabGroup?.selectedWindow ?? window, f = window.frame
            result.append(SavedWindow(x: Double(f.minX), y: Double(f.minY), width: Double(f.width), height: Double(f.height),
                selected: members.firstIndex { $0.window === selected } ?? 0, tabs: members.map { SavedTab(url: $0.address!) }))
        }
        return result
    }

    func save() {
        if frozen { return }
        let now = state()
        OpenTabs.write(now, to: stateFile)
        known.append((Date(), now))
        if known.count > 20 { known.removeFirst() }
    }

    /// Closing a window closes its tabs one after the other, and the application quits after the last one:
    /// the tabs opened again are then those open before the first of these closings.
    func closing(_ page: PageController) {
        if !frozen && !page.isPopup && Date().timeIntervalSince(closingSince) > 3 {
            closingSince = Date()
            beforeClosing = known.last { Date().timeIntervalSince($0.date) > 0.5 }?.windows ?? known.first?.windows ?? state()
        }
        pages.removeAll { $0 === page }
        if frozen { return }
        if pages.contains(where: { !$0.isPopup }) { save() } else { OpenTabs.write(beforeClosing, to: stateFile) }
    }

    /// Ends a page before its view is destroyed. Its event "pagehide" is not sent by WebKit when a view is destroyed, nor when the page
    /// is still loading (produce.php while the console runs), so it is sent here: produce.php uses it to stop the console
    /// and to delete the file telling that the project is running.
    /// The page also loses its name: otherwise window.open() with this name (PLAY clicked again) would load the new page in this view,
    /// which is kept for a moment but no longer visible.
    func leave(_ web: WKWebView) {
        leaving.append(web)
        web.evaluateJavaScript("window.name = ''; window.dispatchEvent(new Event('pagehide')); navigator.sendBeacon = () => true; 1") { _, _ in
            web.stopLoading()
            web.load(URLRequest(url: URL(string: "about:blank")!))
        }
        DispatchQueue.main.asyncAfter(deadline: .now() + 5) { [weak self] in self?.leaving.removeAll { $0 === web } }
    }

    /// The application is quitting: the performance windows are left. True if some pages need a moment to send their last messages.
    func leaveAll() -> Bool {
        pages.filter { $0.isPopup }.forEach { $0.web.uiDelegate = nil; $0.web.navigationDelegate = nil; leave($0.web) }
        return !leaving.isEmpty
    }

    func quit() {
        if pages.contains(where: { !$0.isPopup }) { save() }
        frozen = true
    }
}

// MARK: -

final class PageController: NSWindowController, NSWindowDelegate, NSToolbarDelegate, NSSearchFieldDelegate, NSMenuItemValidation {
    static let style: NSWindow.StyleMask = [.titled, .closable, .miniaturizable, .resizable]
    let browser: Browser, web: WKWebView, isPopup: Bool
    fileprivate(set) var address: String?             // of this tab at the next start
    private var observers: [NSKeyValueObservation] = []
    private var searchItem: NSSearchToolbarItem?
    private var downloads: [WKDownload] = []
    private var shown = false                         // a page was displayed here
    private var crashed = Date.distantPast
    private static let zoomKey = "PageZoom"

    init(browser: Browser, configuration: WKWebViewConfiguration, popup: Bool, frame: NSRect) {
        self.browser = browser
        isPopup = popup
        web = WKWebView(frame: NSRect(origin: .zero, size: frame.size), configuration: configuration)
        let window = NSWindow(contentRect: NSWindow.contentRect(forFrameRect: frame, styleMask: PageController.style), styleMask: PageController.style, backing: .buffered, defer: false)
        super.init(window: window)
        window.isReleasedWhenClosed = false
        window.delegate = self
        window.title = "Bol Processor"
        window.minSize = NSSize(width: 200, height: 120)
        window.isRestorable = false                   // done by OpenTabs
        window.tabbingIdentifier = "org.bolprocessor.pages"
        window.tabbingMode = popup ? .disallowed : .preferred
        window.contentView = web
        if !popup { addToolbar() }
        window.setFrame(frame, display: false)
        web.uiDelegate = self
        web.navigationDelegate = self
        web.allowsMagnification = true
        let zoom = UserDefaults.standard.double(forKey: PageController.zoomKey)
        if zoom > 0 { web.pageZoom = CGFloat(zoom) }
        if #available(macOS 13.3, *) { web.isInspectable = true }
        observers = [
            web.observe(\.title) { [weak self] web, _ in if let t = web.title, !t.isEmpty { self?.window?.title = t } },
            web.observe(\.canGoBack) { [weak self] _, _ in self?.window?.toolbar?.validateVisibleItems() },
            web.observe(\.canGoForward) { [weak self] _, _ in self?.window?.toolbar?.validateVisibleItems() }]
    }
    required init?(coder: NSCoder) { fatalError() }

    func load(_ url: URL) { web.load(URLRequest(url: url, timeoutInterval: 3600)) }

    func windowWillClose(_ notification: Notification) {
        browser.closing(self)
        observers = []
        web.uiDelegate = nil
        web.navigationDelegate = nil
        window?.contentView = NSView()
        browser.leave(web)                            // ends the page: sounds, polling
    }
    func windowDidBecomeKey(_ notification: Notification) { browser.save() }
    func windowDidEndLiveResize(_ notification: Notification) { browser.save() }
    func windowDidMove(_ notification: Notification) { if NSApp.currentEvent?.type == .leftMouseUp { browser.save() } }

    // MARK: toolbar

    private func addToolbar() {
        let bar = NSToolbar(identifier: "org.bolprocessor.toolbar")
        bar.delegate = self
        bar.displayMode = .iconOnly
        bar.allowsUserCustomization = false
        window?.toolbar = bar
        window?.toolbarStyle = .unifiedCompact
    }
    private static let buttons: [(String, String, String, Selector)] = [
        ("back", "chevron.left", "Back", #selector(goBack(_:))),
        ("forward", "chevron.right", "Forward", #selector(goForward(_:))),
        ("reload", "arrow.clockwise", "Reload", #selector(reloadPage(_:))),
        ("home", "house", "Home page of the Bol Processor", #selector(goHome(_:))),
        ("tab", "plus", "New tab", #selector(newTab(_:)))]
    func toolbarDefaultItemIdentifiers(_ toolbar: NSToolbar) -> [NSToolbarItem.Identifier] {
        ["back", "forward", "reload", "home", "tab"].map { NSToolbarItem.Identifier($0) } + [.flexibleSpace, NSToolbarItem.Identifier("search")]
    }
    func toolbarAllowedItemIdentifiers(_ toolbar: NSToolbar) -> [NSToolbarItem.Identifier] { toolbarDefaultItemIdentifiers(toolbar) }
    func toolbar(_ toolbar: NSToolbar, itemForItemIdentifier id: NSToolbarItem.Identifier, willBeInsertedIntoToolbar flag: Bool) -> NSToolbarItem? {
        if id.rawValue == "search" {
            let item = NSSearchToolbarItem(itemIdentifier: id)
            item.searchField.placeholderString = "Find in this page"
            item.searchField.delegate = self
            item.searchField.sendsWholeSearchString = true
            item.searchField.target = self
            item.searchField.action = #selector(findNext(_:))
            searchItem = item
            return item
        }
        guard let b = PageController.buttons.first(where: { $0.0 == id.rawValue }) else { return nil }
        let item = NSToolbarItem(itemIdentifier: id)
        item.image = NSImage(systemSymbolName: b.1, accessibilityDescription: b.2)
        item.label = b.2
        item.toolTip = b.2
        item.isBordered = true
        item.target = self
        item.action = b.3
        item.isNavigational = ["back", "forward"].contains(id.rawValue)
        return item
    }
    @objc func validateToolbarItem(_ item: NSToolbarItem) -> Bool {
        item.itemIdentifier.rawValue == "back" ? web.canGoBack : item.itemIdentifier.rawValue == "forward" ? web.canGoForward : true
    }
    func validateMenuItem(_ item: NSMenuItem) -> Bool {
        item.action == #selector(goBack(_:)) ? web.canGoBack : item.action == #selector(goForward(_:)) ? web.canGoForward : true
    }

    // MARK: actions of the menus and the toolbar

    @objc func goBack(_ sender: Any?) { web.goBack() }
    @objc func goForward(_ sender: Any?) { web.goForward() }
    @objc func reloadPage(_ sender: Any?) { if web.url == nil { load(browser.home) } else { web.reload() } }
    @objc func goHome(_ sender: Any?) { if isPopup { browser.open(browser.home, after: browser.mainPage) } else { load(browser.home) } }
    @objc func newTab(_ sender: Any?) { browser.open(browser.home, after: isPopup ? browser.mainPage : self) }
    override func newWindowForTab(_ sender: Any?) { newTab(sender) }          // the "+" of the tab bar
    @objc func openInBrowser(_ sender: Any?) { if let url = web.url { NSWorkspace.shared.open(url) } }
    @objc func zoomIn(_ sender: Any?) { zoom(web.pageZoom * 1.1) }
    @objc func zoomOut(_ sender: Any?) { zoom(web.pageZoom / 1.1) }
    @objc func actualSize(_ sender: Any?) { zoom(1) }
    private func zoom(_ value: CGFloat) {
        let z = abs(value - 1) < 0.04 ? 1 : min(max(value, 0.4), 4)
        UserDefaults.standard.set(Double(z), forKey: PageController.zoomKey)
        browser.pages.forEach { $0.web.pageZoom = z }
    }
    @objc func printPage(_ sender: Any?) {
        guard let window = window else { return }
        let info = NSPrintInfo.shared
        info.horizontalPagination = .fit
        let operation = web.printOperation(with: info)
        operation.view?.frame = web.bounds
        operation.runModal(for: window, delegate: nil, didRun: nil, contextInfo: nil)
    }
    @objc func findInPage(_ sender: Any?) {
        if searchItem == nil { addToolbar() }                                 // popup window
        searchItem?.beginSearchInteraction()
    }
    @objc func findNext(_ sender: Any?) { find(backwards: false) }
    @objc func findPrevious(_ sender: Any?) { find(backwards: true) }
    private func find(backwards: Bool) {
        guard let text = searchItem?.searchField.stringValue, !text.isEmpty else { return }
        let c = WKFindConfiguration()
        c.backwards = backwards
        c.caseSensitive = false
        web.find(text, configuration: c) { if !$0.matchFound { NSSound.beep() } }
    }

    fileprivate func alert(_ text: String, _ detail: String = "", buttons: [String] = ["OK"], accessory: NSView? = nil, done: @escaping (Bool) -> Void) {
        let a = NSAlert()
        a.messageText = text
        a.informativeText = detail
        buttons.forEach { a.addButton(withTitle: $0) }
        a.accessoryView = accessory
        a.window.preventsApplicationTerminationWhenModal = false
        guard let window = window, window.isVisible else { done(a.runModal() == .alertFirstButtonReturn); return }
        a.beginSheetModal(for: window) { done($0 == .alertFirstButtonReturn) }
        if accessory != nil { a.window.makeFirstResponder(accessory) }
    }
}

// MARK: - pages

extension PageController: WKNavigationDelegate {
    func webView(_ webView: WKWebView, decidePolicyFor action: WKNavigationAction, decisionHandler: @escaping (WKNavigationActionPolicy) -> Void) {
        guard let url = action.request.url else { decisionHandler(.cancel); return }
        let mainFrame = action.targetFrame?.isMainFrame ?? true
        if mainFrame && !browser.isLocal(url) {                               // other sites: the user's web browser
            decisionHandler(.cancel)
            NSWorkspace.shared.open(url)
            if !shown && !isPopup { DispatchQueue.main.async { self.close() } }
            return
        }
        if action.shouldPerformDownload { decisionHandler(.download); return }
        if action.navigationType == .linkActivated && action.modifierFlags.contains(.command) && action.targetFrame != nil {
            decisionHandler(.cancel)
            browser.open(url, after: isPopup ? browser.mainPage : self, select: action.modifierFlags.contains(.shift))
            return
        }
        if action.navigationType == .formResubmitted {
            alert("Send the form again?", "This page is the result of a form. Reloading it performs the same action again.", buttons: ["Send", "Cancel"]) {
                decisionHandler($0 ? .allow : .cancel)
            }
            return
        }
        decisionHandler(.allow)
    }

    func webView(_ webView: WKWebView, decidePolicyFor response: WKNavigationResponse, decisionHandler: @escaping (WKNavigationResponsePolicy) -> Void) {
        // The page replaced is told that it ends. WebKit does it itself, but not for a page still loading (produce.php while the console runs).
        let decide = { (policy: WKNavigationResponsePolicy) in
            guard policy == .allow, response.isForMainFrame, webView.url != nil else { decisionHandler(policy); return }
            webView.evaluateJavaScript("if(document.readyState != 'complete') { window.dispatchEvent(new Event('pagehide')); navigator.sendBeacon = () => true; } 1") { _, _ in decisionHandler(policy) }
        }
        let disposition = (response.response as? HTTPURLResponse)?.value(forHTTPHeaderField: "Content-Disposition") ?? ""
        decide(!response.canShowMIMEType || disposition.lowercased().hasPrefix("attachment") ? .download : .allow)
    }

    func webView(_ webView: WKWebView, didCommit navigation: WKNavigation!) {
        shown = true
        if isPopup { return }
        address = webView.url.flatMap { OpenTabs.address(for: $0, former: address) }
        browser.save()
    }

    func webView(_ webView: WKWebView, didFailProvisionalNavigation navigation: WKNavigation!, withError error: Error) {
        let e = error as NSError
        if e.code == NSURLErrorCancelled || (e.domain == "WebKitErrorDomain" && e.code == 102) { return }     // stopped, or became a download
        alert("This page could not be displayed", e.localizedDescription) { _ in }
    }

    func webViewWebContentProcessDidTerminate(_ webView: WKWebView) {
        // The page of a performance is not loaded again: it would play again. Nor a page that stops at once each time.
        let again = address != nil && Date().timeIntervalSince(crashed) > 30
        crashed = Date()
        if again { webView.load(URLRequest(url: URL(string: address!, relativeTo: browser.base)!.absoluteURL, timeoutInterval: 3600)) }
        else { alert("This page stopped working", "Close this window, or reload it.") { _ in } }
    }

    func webView(_ webView: WKWebView, navigationAction: WKNavigationAction, didBecome download: WKDownload) { begin(download) }
    func webView(_ webView: WKWebView, navigationResponse: WKNavigationResponse, didBecome download: WKDownload) { begin(download) }
}

extension PageController: WKDownloadDelegate {
    private func begin(_ download: WKDownload) {
        download.delegate = self
        downloads.append(download)
    }
    func download(_ download: WKDownload, decideDestinationUsing response: URLResponse, suggestedFilename name: String, completionHandler: @escaping (URL?) -> Void) {
        let panel = NSSavePanel()
        panel.nameFieldStringValue = name
        panel.isExtensionHidden = false
        panel.directoryURL = FileManager.default.urls(for: .downloadsDirectory, in: .userDomainMask).first
        let done: (NSApplication.ModalResponse) -> Void = { result in
            guard result == .OK, let url = panel.url else { completionHandler(nil); return }
            try? FileManager.default.removeItem(at: url)      // replacing it was confirmed in the panel, and WKDownload refuses an existing file
            completionHandler(url)
        }
        if let window = window, window.isVisible { panel.beginSheetModal(for: window, completionHandler: done) } else { panel.begin(completionHandler: done) }
    }
    private func end(_ download: WKDownload) {
        downloads.removeAll { $0 === download }
        if !shown && downloads.isEmpty { close() }            // a tab opened by the link of the file
    }
    func downloadDidFinish(_ download: WKDownload) { end(download) }
    func download(_ download: WKDownload, didFailWithError error: Error, resumeData: Data?) {
        if (error as NSError).code == NSURLErrorCancelled { end(download); return }
        alert("The file was not downloaded", error.localizedDescription) { _ in self.end(download) }
    }
}

extension PageController: WKUIDelegate {
    func webView(_ webView: WKWebView, createWebViewWith configuration: WKWebViewConfiguration, for action: WKNavigationAction, windowFeatures: WKWindowFeatures) -> WKWebView? {
        if let url = action.request.url, !url.absoluteString.isEmpty, !browser.isLocal(url) {
            NSWorkspace.shared.open(url)
            return nil
        }
        // WebKit loads the page in the view returned
        if windowFeatures.width != nil || windowFeatures.height != nil {
            return browser.openPopup(configuration: configuration, features: windowFeatures, from: self).web
        }
        return browser.open(nil, configuration: configuration, after: isPopup ? browser.mainPage : self).web
    }
    func webViewDidClose(_ webView: WKWebView) { close() }

    /// window.open() with the name of a window already open: WebKit loads the page there and asks to bring it to the front.
    /// This method is not in the public WKUIDelegate protocol: without it the window would only stay behind.
    @objc(_focusWebView:) func focusWebView(_ webView: WKWebView) { window?.makeKeyAndOrderFront(nil) }

    func webView(_ webView: WKWebView, runJavaScriptAlertPanelWithMessage message: String, initiatedByFrame frame: WKFrameInfo, completionHandler: @escaping () -> Void) {
        alert(message) { _ in completionHandler() }
    }
    func webView(_ webView: WKWebView, runJavaScriptConfirmPanelWithMessage message: String, initiatedByFrame frame: WKFrameInfo, completionHandler: @escaping (Bool) -> Void) {
        alert(message, buttons: ["OK", "Cancel"], done: completionHandler)
    }
    func webView(_ webView: WKWebView, runJavaScriptTextInputPanelWithPrompt prompt: String, defaultText: String?, initiatedByFrame frame: WKFrameInfo, completionHandler: @escaping (String?) -> Void) {
        let field = NSTextField(frame: NSRect(x: 0, y: 0, width: 300, height: 24))
        field.stringValue = defaultText ?? ""
        alert(prompt, buttons: ["OK", "Cancel"], accessory: field) { completionHandler($0 ? field.stringValue : nil) }
    }
    func webView(_ webView: WKWebView, runOpenPanelWith parameters: WKOpenPanelParameters, initiatedByFrame frame: WKFrameInfo, completionHandler: @escaping ([URL]?) -> Void) {
        let panel = NSOpenPanel()
        panel.allowsMultipleSelection = parameters.allowsMultipleSelection
        panel.canChooseDirectories = parameters.allowsDirectories
        panel.canChooseFiles = !parameters.allowsDirectories
        guard let window = window else { completionHandler(nil); return }
        panel.beginSheetModal(for: window) { completionHandler($0 == .OK ? panel.urls : nil) }
    }
}
