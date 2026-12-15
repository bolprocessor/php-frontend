/*  main.swift
    Standalone application of the Bol Processor on MacOS (BolProcessor.app), the counterpart of BolProcessor.exe on Windows.
    Copyright (c) 2026 by Bernard Bel and contributors
    Part of the Bol Processor (https://bolprocessor.org), BSD licence (License.txt at the root of the distribution).

    Folder of the application (any folder the user can write to, normally ~/BolProcessor):
        BolProcessor.app       this program, with PHP and the templates of the configuration (Contents/Resources/runtime)
        www/                   the Bol Processor (php/, ctests/, bp...), filled by BolProcessorInstaller.pkg,
                               or a link to it if it was moved, e.g. to an external disk (Location.swift)
        logs/                  launcher.txt, apache_error.log, php_errors.log, php-fpm.log (created here)
        tmp/                   configuration files, PHP sessions and uploads, open_tabs.json (created here)
    BolProcessor.app may be moved, e.g. to /Applications: it remembers its folder.

    What it does: see ../README.md
    2026-12-15 - by Claude
*/
import Cocoa

final class AppDelegate: NSObject, NSApplicationDelegate {
    private var server: Server?, browser: Browser?
    private var moving = false
    private var activity: NSObjectProtocol?, signals: [DispatchSourceSignal] = []
    private let site = "https://bolprocessor.org/"

    // MARK: folder

    /// File menu: moves 'www' (interface, projects, sounds...) to another place, then starts the application again
    @objc private func moveFiles(_ sender: Any?) {
        guard let server = server, browser != nil, !moving else { return }
        let source = Location.real(server.root + "/www")
        guard Location.alert("Move the folder ‘www’ to another place?",
            "‘www’ holds the Bol Processor, your projects and your sounds. It is now in:\n\(source)\n\nYou can move it to an external disk, or back to the folder of the application:\n\(server.root)",
            "Choose Place…", "Cancel") == 0,
            let chosen = Location.chooseFolder("Choose the disk or folder that will contain the files. A folder ‘BolProcessor’ will be created there, holding ‘www’.", button: "Choose", create: true, at: "/Volumes")
        else { return }
        moveFiles(to: Mover.target(in: chosen))
    }

    func moveFiles(to target: String) {
        guard let server = server, let browser = browser, !moving else { return }
        let mover = Mover(root: server.root, target: target)
        if let reason = mover.refusal() { _ = Location.alert("‘www’ can't be moved there", reason, "OK"); return }
        let adopt = mover.occupied
        let question = adopt
            ? Location.alert("Use the Bol Processor found in this place?", "\(target)\n\nIt will be used as it is. The present files are not copied to it. They are kept in:\n\(mover.source)\n(under another name if this is the folder of the application)\n\nSave your changes first: all pages will be closed, then opened again.", "Use It", "Cancel")
            : Location.alert("Move ‘www’ now?", "From:\n\(mover.source)\n\nTo:\n\(target)\n\nSave your changes first: all pages will be closed, then opened again. If the files are copied to another disk, the former ones are put in the Trash.", "Move", "Cancel")
        if question != 0 { return }
        moving = true
        browser.quit()
        NSApp.windows.forEach { $0.orderOut(nil) }
        let window = MoveWindow(mover)
        DispatchQueue.global(qos: .userInitiated).async {
            server.stop()
            server.note("Moving www from \(mover.source) to \(target)")
            var failure: String?
            do { if adopt { try mover.adopt() } else { try mover.move() } }
            catch { failure = (error as? Mover.Failure)?.text ?? error.localizedDescription }
            server.note(failure.map { "Not moved: " + ($0.isEmpty ? "cancelled" : $0) } ?? "Moved")
            DispatchQueue.main.async {
                window.close()
                if let text = failure {
                    if !text.isEmpty { _ = Location.alert("‘www’ was not moved", text + "\n\nNothing was changed.", "OK") }
                    self.restart()
                }
                else if let left = mover.leftover, !adopt {
                    NSWorkspace.shared.recycle([URL(fileURLWithPath: left)]) { _, error in
                        DispatchQueue.main.async {
                            if error != nil { _ = Location.alert("‘www’ was moved", "The former files could not be put in the Trash. You can delete this folder:\n\(left)", "OK") }
                            self.restart()
                        }
                    }
                }
                else { self.restart() }
            }
        }
    }

    private func restart() {
        let p = Process()
        p.executableURL = URL(fileURLWithPath: "/bin/sh")
        p.arguments = ["-c", "while /bin/kill -0 \"$0\" 2>/dev/null; do /bin/sleep 0.2; done; exec /usr/bin/open \"$1\"", String(getpid()), Bundle.main.bundlePath]
        try? p.run()
        moving = false
        browser = nil
        server = nil
        NSApp.terminate(nil)
    }

    /// The installer copied the projects of a former BolProcessor.app (PHP Desktop) and left its path in tmp/former_application.txt
    private func formerApplication(_ folder: String) {
        let file = folder + "/tmp/former_application.txt"
        guard let text = try? String(contentsOfFile: file, encoding: .utf8) else { return }
        let path = text.trimmingCharacters(in: .whitespacesAndNewlines)
        guard path.hasSuffix("/BolProcessor.app"), path != Bundle.main.bundlePath,
              FileManager.default.fileExists(atPath: path + "/Contents/Resources/www") else { unlink(file); return }
        let a = NSAlert()
        a.messageText = "Move the former BolProcessor.app to the Trash?"
        a.informativeText = "\(path)\n\nIts projects and settings were copied to:\n\(folder)/www\n\nYou can keep it until you have checked them."
        a.addButton(withTitle: "Move to Trash")
        a.addButton(withTitle: "Ask Me Later")
        a.addButton(withTitle: "Keep It")
        switch a.runModal() {
        case .alertFirstButtonReturn:
            NSWorkspace.shared.recycle([URL(fileURLWithPath: path)]) { _, error in
                if error == nil { unlink(file); return }
                DispatchQueue.main.async {
                    let e = NSAlert()
                    e.messageText = "The former application could not be moved to the Trash"
                    e.informativeText = "Do it in the Finder:\n\(path)"
                    e.runModal()
                }
            }
        case .alertThirdButtonReturn: unlink(file)
        default: break
        }
    }

    private func fail(_ title: String, _ text: String) {
        let a = NSAlert()
        a.alertStyle = .critical
        a.messageText = title
        a.informativeText = text
        NSApp.activate(ignoringOtherApps: true)
        a.runModal()
        NSApp.terminate(nil)
    }

    // MARK: application

    func applicationDidFinishLaunching(_ notification: Notification) {
        NSApp.mainMenu = menu()
        #if BPTEST
        TestHook.questions()
        #endif
        guard let found = Location.find(site: site) else { NSApp.terminate(nil); return }
        let folder = Location.real(found)
        let server = Server(root: folder, runtime: Bundle.main.resourcePath! + "/runtime")
        guard server.takeLock() else {
            fail("The Bol Processor is already running", "Another copy of BolProcessor.app uses this folder:\n\(folder)")
            return
        }
        // Read by install_bolprocessor.sh: folder to update, and place of the application if the user moved it
        UserDefaults.standard.set(folder, forKey: "Folder")
        if !Bundle.main.bundlePath.contains("/AppTranslocation/") { UserDefaults.standard.set(Bundle.main.bundlePath, forKey: "Application") }
        self.server = server
        // The web server and the console keep their full speed while the windows are hidden
        activity = ProcessInfo.processInfo.beginActivity(options: [.userInitiatedAllowingIdleSystemSleep, .latencyCritical], reason: "Web server of the Bol Processor")
        for s in [SIGTERM, SIGINT] {                                  // ended by the installer, by log-out or from a terminal
            signal(s, SIG_IGN)
            let source = DispatchSource.makeSignalSource(signal: s, queue: .main)
            source.setEventHandler { RunLoop.main.perform { NSApp.terminate(nil) } }     // out of the main queue, which would be blocked
            source.resume()
            signals.append(source)
        }
        DispatchQueue.global(qos: .userInitiated).async {
            do {
                try server.start()
                DispatchQueue.main.async {
                    self.browser = Browser(port: server.port, root: folder)
                    self.browser!.restore()
                    NSApp.activate(ignoringOtherApps: true)
                    #if BPTEST
                    TestHook.start(self.browser!, root: folder, move: { self.moveFiles(to: $0) })
                    #endif
                    self.formerApplication(folder)
                }
            }
            catch { DispatchQueue.main.async { self.fail("The Bol Processor could not start", (error as? ServerError)?.text ?? error.localizedDescription) } }
        }
    }

    func applicationShouldTerminateAfterLastWindowClosed(_ sender: NSApplication) -> Bool { browser != nil && !moving }
    func applicationShouldTerminate(_ sender: NSApplication) -> NSApplication.TerminateReply {
        if moving { return .terminateCancel }
        guard let browser = browser else { return .terminateNow }
        browser.quit()                                // the tabs of the next start are recorded before the pages are left
        if !browser.leaveAll() { return .terminateNow }
        // Not DispatchQueue.main.asyncAfter: MacOS waits for the answer in a loop of its own
        let timer = Timer(timeInterval: 1, repeats: false) { _ in sender.reply(toApplicationShouldTerminate: true) }
        RunLoop.main.add(timer, forMode: .common)
        RunLoop.main.add(timer, forMode: .modalPanel)
        return .terminateLater
    }
    func applicationShouldHandleReopen(_ sender: NSApplication, hasVisibleWindows: Bool) -> Bool { true }
    func applicationSupportsSecureRestorableState(_ app: NSApplication) -> Bool { true }
    func applicationWillTerminate(_ notification: Notification) {
        browser?.quit()
        server?.stop()
    }

    // MARK: menus

    @objc private func newTab(_ sender: Any?) { if let b = browser { b.open(b.home, after: b.mainPage) } }
    @objc private func newWindow(_ sender: Any?) { if let b = browser { b.open(b.home, after: nil) } }
    @objc private func showFiles(_ sender: Any?) { if let s = server { NSWorkspace.shared.open(URL(fileURLWithPath: s.root + "/www")) } }
    @objc private func showLogs(_ sender: Any?) { if let s = server { NSWorkspace.shared.open(URL(fileURLWithPath: s.root + "/logs")) } }
    @objc private func openSite(_ sender: Any?) { NSWorkspace.shared.open(URL(string: site)!) }
    @objc private func openInstall(_ sender: Any?) { NSWorkspace.shared.open(URL(string: site + "quick-install-macos/")!) }

    private func menu() -> NSMenu {
        let bar = NSMenu()
        func add(_ title: String, _ items: [NSMenuItem]) -> NSMenu {
            let m = NSMenu(title: title), holder = NSMenuItem()
            items.forEach(m.addItem)
            holder.submenu = m
            bar.addItem(holder)
            return m
        }
        func item(_ title: String, _ action: Selector?, _ key: String = "", _ modifiers: NSEvent.ModifierFlags = .command, mine: Bool = false) -> NSMenuItem {
            let i = NSMenuItem(title: title, action: action, keyEquivalent: key)
            i.keyEquivalentModifierMask = modifiers
            if mine { i.target = self }
            return i
        }
        let line = { NSMenuItem.separator() }
        _ = add("Bol Processor", [
            item("About the Bol Processor", #selector(NSApplication.orderFrontStandardAboutPanel(_:))), line(),
            item("Hide Bol Processor", #selector(NSApplication.hide(_:)), "h"),
            item("Hide Others", #selector(NSApplication.hideOtherApplications(_:)), "h", [.command, .option]),
            item("Show All", #selector(NSApplication.unhideAllApplications(_:))), line(),
            item("Quit Bol Processor", #selector(NSApplication.terminate(_:)), "q")])
        _ = add("File", [
            item("New Tab", #selector(newTab(_:)), "t", mine: true),
            item("New Window", #selector(newWindow(_:)), "n", mine: true),
            item("Close", #selector(NSWindow.performClose(_:)), "w"), line(),
            item("Show the Folder of the Bol Processor", #selector(showFiles(_:)), mine: true),
            item("Move ‘www’ to Another Place…", #selector(moveFiles(_:)), mine: true),
            item("Show the Logs", #selector(showLogs(_:)), mine: true),
            item("Open This Page in My Web Browser", #selector(PageController.openInBrowser(_:))), line(),
            item("Print…", #selector(PageController.printPage(_:)), "p")])
        _ = add("Edit", [
            item("Undo", Selector(("undo:")), "z"), item("Redo", Selector(("redo:")), "z", [.command, .shift]), line(),
            item("Cut", #selector(NSText.cut(_:)), "x"), item("Copy", #selector(NSText.copy(_:)), "c"),
            item("Paste", #selector(NSText.paste(_:)), "v"),
            item("Paste and Match Style", #selector(NSTextView.pasteAsPlainText(_:)), "v", [.command, .option, .shift]),
            item("Delete", #selector(NSText.delete(_:))),
            item("Select All", #selector(NSText.selectAll(_:)), "a"), line(),
            item("Find…", #selector(PageController.findInPage(_:)), "f"),
            item("Find Next", #selector(PageController.findNext(_:)), "g"),
            item("Find Previous", #selector(PageController.findPrevious(_:)), "g", [.command, .shift])])
        _ = add("View", [
            item("Reload Page", #selector(PageController.reloadPage(_:)), "r"), line(),
            item("Zoom In", #selector(PageController.zoomIn(_:)), "+"), item("Zoom Out", #selector(PageController.zoomOut(_:)), "-"),
            item("Actual Size", #selector(PageController.actualSize(_:)), "0"), line(),
            item("Back", #selector(PageController.goBack(_:)), "["), item("Forward", #selector(PageController.goForward(_:)), "]"),
            item("Home", #selector(PageController.goHome(_:)), "h", [.command, .shift])])
        let windows = add("Window", [
            item("Minimize", #selector(NSWindow.performMiniaturize(_:)), "m"), item("Zoom", #selector(NSWindow.performZoom(_:))), line(),
            item("Bring All to Front", #selector(NSApplication.arrangeInFront(_:)))])
        let help = add("Help", [
            item("Website of the Bol Processor", #selector(openSite(_:)), mine: true),
            item("Installation and Updates", #selector(openInstall(_:)), mine: true)])
        NSApp.windowsMenu = windows
        NSApp.helpMenu = help
        return bar
    }
}

let app = NSApplication.shared
let delegate = AppDelegate()
app.delegate = delegate
app.setActivationPolicy(.regular)
app.run()
