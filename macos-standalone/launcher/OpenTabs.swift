/*  OpenTabs.swift
    Tabs opened again at the next start of BolProcessor.app (tmp/open_tabs.json).
    Copyright (c) 2026 by Bernard Bel and contributors
    Part of the Bol Processor (https://bolprocessor.org), BSD licence (License.txt at the root of the distribution).
    Only pages whose address is enough to display them are kept: a performance window (produce.php) would play again,
    and a page displayed after a form would ask to send the form again.
    On Windows this is done by php/open_tabs.js and launcher/open_tabs.h: the list of pages is the same.
    2026-12-15 - by Claude
*/
import Foundation

struct SavedTab: Codable, Equatable { var url: String }          // e.g. "/php/grammar.php?file=ctests%2F-gr.Mozart"
struct SavedWindow: Codable, Equatable {
    var x, y, width, height: Double
    var selected: Int
    var tabs: [SavedTab]
}

enum OpenTabs {
    /// Pages opened again, with the only parameter kept (same list as PAGES in php/open_tabs.js)
    static let pages = ["index": "path", "grammar": "file", "data": "file", "tonality": "file", "csound": "file",
        "supercollider": "file", "csorchestra": "file", "scsynthdef": "file", "objects": "file", "oscresource": "file",
        "timebase": "file", "script": "file", "glossary": "file", "interaction": "file", "alphabet": "file"]
    static let maximum = 40

    private static func page(of path: String) -> String? {
        guard path.hasPrefix("/php/"), path.hasSuffix(".php") else { return nil }
        return String(path.dropFirst(5).dropLast(4))
    }

    /// Address to keep for a tab showing `url`, nil if this page is not opened again.
    /// After a form, the address of a page has no parameter: the former one of the same page is kept.
    static func address(for url: URL, former: String?) -> String? {
        guard let parts = URLComponents(url: url, resolvingAgainstBaseURL: false),
              let page = page(of: parts.path), let name = pages[page] else { return nil }
        let query = (parts.percentEncodedQuery ?? "").replacingOccurrences(of: "+", with: "%20")
        for item in query.split(separator: "&") {
            let pair = item.split(separator: "=", maxSplits: 1).map(String.init)
            guard pair.count == 2, pair[0] == name, let value = pair[1].removingPercentEncoding, !value.isEmpty else { continue }
            return parts.path + "?" + name + "=" + encode(value)
        }
        if let former = former, former.hasPrefix(parts.path + "?") { return former }
        return page == "index" ? parts.path : nil
    }

    static func encode(_ value: String) -> String {
        var allowed = CharacterSet(charactersIn: "a"..."z")
        allowed.insert(charactersIn: "ABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789-_.~!*()'")
        return value.addingPercentEncoding(withAllowedCharacters: allowed) ?? value
    }

    /// False if the file or folder of the address (relative to www) no longer exists: the page would ask to create it
    static func exists(_ address: String, www: String) -> Bool {
        guard let equal = address.firstIndex(of: "=") else { return true }
        guard let name = String(address[address.index(after: equal)...]).removingPercentEncoding else { return false }
        return FileManager.default.fileExists(atPath: www + "/" + name)
    }

    static func read(_ file: String, www: String) -> [SavedWindow] {
        guard let data = FileManager.default.contents(atPath: file),
              let windows = try? JSONDecoder().decode([SavedWindow].self, from: data) else { return [] }
        var count = 0
        return windows.compactMap { window in
            var w = window
            let selected = w.tabs.indices.contains(w.selected) ? w.tabs[w.selected] : nil
            w.tabs = w.tabs.filter { tab in
                guard let url = URL(string: "http://127.0.0.1" + tab.url), address(for: url, former: nil) == tab.url,
                      exists(tab.url, www: www), count < maximum else { return false }
                count += 1
                return true
            }
            w.selected = selected.flatMap { w.tabs.firstIndex(of: $0) } ?? 0
            return w.tabs.isEmpty ? nil : w
        }
    }

    static func write(_ windows: [SavedWindow], to file: String) {
        let encoder = JSONEncoder()
        encoder.outputFormatting = [.prettyPrinted, .withoutEscapingSlashes]
        if let data = try? encoder.encode(windows) { try? data.write(to: URL(fileURLWithPath: file), options: .atomic) }
    }
}
