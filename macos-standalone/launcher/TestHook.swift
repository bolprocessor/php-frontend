/*  TestHook.swift
    Tests of BolProcessor.app without touching the screen: only compiled with -D BPTEST (TEST=1 ./build-standalone.sh).
    Copyright (c) 2026 by Bernard Bel and contributors
    Part of the Bol Processor (https://bolprocessor.org), BSD licence (License.txt at the root of the distribution).
    Commands are written to tmp/test_in.txt, answers read in tmp/test_out.txt:
        list             windows, tabs and addresses
        js <n> <code>    runs JavaScript in page n
        shot <n> <file>  picture of page n (png)
        close <n>        closes the window of page n; closegroup <n>: and its other tabs
        do <n> <name>    performs an action of the menus, e.g. "do 0 reloadPage:"
        sheet <n> <b>    presses button b (0, 1...) of the sheet of page n; modal <b>: of the question displayed
        move <path>      as "Move ‘www’ to Another Place" of the File menu (path of the new www)
    2026-12-15 - by Claude
*/
#if BPTEST
import Cocoa
import WebKit

enum TestHook {
    static var timer: Timer?, early: Timer?
    private static let beside = Bundle.main.bundleURL.deletingLastPathComponent().path

    /// Place "chosen" in a panel: content of tmp/test_folder.txt next to the application
    static func chosen() -> String? {
        (try? String(contentsOfFile: beside + "/tmp/test_folder.txt", encoding: .utf8))?.trimmingCharacters(in: .newlines)
    }

    /// Questions asked before the pages exist: written to tmp/test_question.txt, answered by the number of a button in tmp/test_answer.txt
    static func questions() {
        early = Timer(timeInterval: 0.2, repeats: true) { _ in
            func text(_ view: NSView?) -> [String] { ((view as? NSTextField).map { [$0.stringValue] } ?? []) + (view?.subviews.flatMap(text) ?? []) }
            let file = beside + "/tmp/test_question.txt", answer = beside + "/tmp/test_answer.txt"
            guard let window = NSApp.modalWindow else { unlink(file); return }
            try? text(window.contentView).joined(separator: "\n").write(toFile: file, atomically: true, encoding: .utf8)
            if let n = (try? String(contentsOfFile: answer, encoding: .utf8)).flatMap({ Int($0.trimmingCharacters(in: .whitespacesAndNewlines)) }) {
                unlink(answer); unlink(file)
                NSApp.stopModal(withCode: .init(rawValue: 1000 + n))
            }
        }
        RunLoop.main.add(early!, forMode: .common)
    }

    static func start(_ browser: Browser, root: String, move: @escaping (String) -> Void) {
        let input = root + "/tmp/test_in.txt", output = root + "/tmp/test_out.txt"
        func answer(_ text: String) { try? (text + "\n").write(toFile: output, atomically: true, encoding: .utf8) }
        timer = Timer(timeInterval: 0.1, repeats: true) { _ in
            guard let text = try? String(contentsOfFile: input, encoding: .utf8) else { return }
            unlink(input)
            let words = text.trimmingCharacters(in: .newlines).split(separator: " ", maxSplits: 2).map(String.init)
            let n = words.count > 1 ? Int(words[1]) ?? 0 : 0
            if words.first == "list" {
                answer(browser.pages.enumerated().map { i, p in
                    "\(i) \(p.isPopup ? "popup" : "tab") \(p.web.frame.size) sheet=\(p.window?.attachedSheet != nil) key=\(p.window?.isKeyWindow == true) front=\(NSApp.orderedWindows.first === p.window) tabs=\(p.window?.tabGroup?.windows.count ?? 0) loading=\(p.web.isLoading) “\(p.window?.title ?? "")” \(p.web.url?.absoluteString ?? "-") saved=\(p.address ?? "-")"
                }.joined(separator: "\n"))
                return
            }
            if words.first == "move" { answer("moving"); DispatchQueue.main.async { move(words.dropFirst().joined(separator: " ")) }; return }
            if words.first == "modal" {                 // "modal <n>": presses button n of the question displayed
                let there = NSApp.modalWindow != nil
                NSApp.stopModal(withCode: .init(rawValue: 1000 + n)); answer("\(there)"); return
            }
            guard browser.pages.indices.contains(n) else { answer("no page \(n)"); return }
            let page = browser.pages[n]
            switch words.first {
            case "js": page.web.evaluateJavaScript(words[2]) { r, e in answer(e.map { "ERROR \($0)" } ?? "\(r ?? "undefined")") }
            case "shot": page.web.takeSnapshot(with: nil) { image, e in
                if let t = image?.tiffRepresentation, let png = NSBitmapImageRep(data: t)?.representation(using: .png, properties: [:]) {
                    try? png.write(to: URL(fileURLWithPath: words[2])); answer("done")
                } else { answer("ERROR \(String(describing: e))") } }
            case "close": page.window?.performClose(nil); answer("done")
            case "closegroup": (page.window?.tabGroup?.windows ?? []).forEach { $0.close() }; answer("done")
            case "do": page.window?.makeKeyAndOrderFront(nil); _ = NSApp.sendAction(Selector((words[2])), to: page, from: nil); answer("done")
            case "sheet":                               // "sheet <n> <button>": presses a button of the sheet of page n
                if let s = page.window?.attachedSheet { page.window?.endSheet(s, returnCode: .init(rawValue: 1000 + (Int(words[2]) ?? 0))) }
                answer("done")
            default: answer("unknown command")
            }
        }
        RunLoop.main.add(timer!, forMode: .common)
    }
}
#endif
