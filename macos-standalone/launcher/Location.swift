/*  Location.swift
    Where the files are: finding the folder of the application, and moving 'www' to another place, e.g. an external disk.
    Copyright (c) 2026 by Bernard Bel and contributors
    Part of the Bol Processor (https://bolprocessor.org), BSD licence (License.txt at the root of the distribution).
    Once moved, 'www' is a symbolic link in the folder of the application. A link made by hand works the same way,
    and install_bolprocessor.sh follows it. The link is found broken when the disk is not connected.
    2026-12-15 - by Claude
*/
import Cocoa

enum Location {
    private static let files = FileManager.default
    enum State { case ready, none, absent(String) }      // absent: path that was expected on a disk not connected

    static func holdsInterface(_ www: String) -> Bool { files.fileExists(atPath: www + "/php/index.php") }

    static func linkTarget(_ path: String) -> String? {
        guard let target = try? files.destinationOfSymbolicLink(atPath: path) else { return nil }
        return target.hasPrefix("/") ? target : (path as NSString).deletingLastPathComponent + "/" + target
    }

    static func real(_ path: String) -> String {
        guard let pointer = realpath(path, nil) else { return path }
        defer { free(pointer) }
        return String(cString: pointer)
    }

    static func state(_ folder: String) -> State {
        let www = folder + "/www"
        if holdsInterface(www) { return .ready }
        if let target = linkTarget(www), !files.fileExists(atPath: target) { return .absent(target) }
        let parts = folder.split(separator: "/")
        if parts.count > 1, parts[0] == "Volumes", !files.fileExists(atPath: "/Volumes/" + parts[1]) { return .absent(folder) }
        return .none
    }

    static func alert(_ title: String, _ text: String, _ buttons: String...) -> Int {
        let a = NSAlert()
        a.messageText = title
        a.informativeText = text
        buttons.forEach { a.addButton(withTitle: $0) }
        NSApp.activate(ignoringOtherApps: true)
        return a.runModal().rawValue - NSApplication.ModalResponse.alertFirstButtonReturn.rawValue
    }

    static func chooseFolder(_ message: String, button: String, create: Bool, at place: String? = nil) -> String? {
        #if BPTEST
        return TestHook.chosen()
        #else
        let panel = NSOpenPanel()
        panel.canChooseDirectories = true
        panel.canChooseFiles = false
        panel.canCreateDirectories = create
        panel.message = message
        panel.prompt = button
        if let place = place { panel.directoryURL = URL(fileURLWithPath: place) }
        return panel.runModal() == .OK ? panel.url?.path : nil
        #endif
    }

    /// Folder holding www: next to the application, otherwise the last one used, otherwise the usual places. Nil: quit.
    /// A folder on a disk that is not connected is waited for: another installation must not be used in its place.
    static func find(site: String) -> String? {
        let beside = Bundle.main.bundleURL.resolvingSymlinksInPath().deletingLastPathComponent().path
        let remembered = UserDefaults.standard.string(forKey: "Folder")
        let places = [beside, remembered, NSHomeDirectory() + "/BolProcessor", "/Applications/BolProcessor"].compactMap { $0 }
        while true {
            var missing: (folder: String, path: String)?
            search: for place in places {
                switch state(place) {
                case .ready: return place
                case .absent(let path): missing = (place, path); break search
                case .none: continue
                }
            }
            let answer: Int
            if let m = missing {
                let parts = m.path.split(separator: "/")
                let onDisk = parts.count > 1 && parts[0] == "Volumes" && !files.fileExists(atPath: "/Volumes/" + parts[1])
                answer = alert(onDisk ? "The disk ‘\(parts[1])’ is not connected" : "The folder ‘www’ of the Bol Processor was not found",
                    "The files of the Bol Processor are in:\n\(m.path)\n\n" + (onDisk ? "Connect the disk, then click Try Again. If the disk was renamed or the folder was moved, choose its new place."
                        : "If you moved or renamed this folder, choose its new place."), "Try Again", "Choose Folder…", "Quit")
                if answer == 0 { continue }
            }
            else {
                answer = alert("The folder of the Bol Processor was not found",
                    "BolProcessor.app needs the folder ‘www’ installed with it.\n\nIf you moved it, choose the folder that contains ‘www’. Otherwise install the Bol Processor with BolProcessorInstaller.pkg.",
                    "Get the Installer", "Choose Folder…", "Quit")
                if answer == 0 { NSWorkspace.shared.open(URL(string: site + "quick-install-macos/")!); return nil }
            }
            if answer != 1 { return nil }
            guard let chosen = chooseFolder("Choose the folder ‘www’ of the Bol Processor, or the folder that contains it.", button: "Choose", create: false) else { continue }
            let www = holdsInterface(chosen) ? chosen : chosen + "/www"
            guard holdsInterface(www) else {
                _ = alert("This folder is not that of the Bol Processor", chosen, "OK")
                continue
            }
            let folder = (www as NSString).deletingLastPathComponent
            // The link of the folder of the application is made again, unless another complete folder was chosen
            if let m = missing, linkTarget(m.folder + "/www") != nil, !files.fileExists(atPath: folder + "/logs") {
                if let error = replace(m.folder + "/www", linkTo: real(www)) { _ = alert("The new place could not be recorded", error, "OK"); continue }
                return m.folder
            }
            if (www as NSString).lastPathComponent == "www" { return folder }
            _ = alert("This folder must be named ‘www’", www, "OK")
        }
    }

    /// Replaces a link by a link to another place
    private static func replace(_ link: String, linkTo target: String) -> String? {
        let new = link + ".new"
        unlink(new)
        if symlink(target, new) != 0 || rename(new, link) != 0 { return "\(link): \(String(cString: strerror(errno)))" }
        return nil
    }
}

// MARK: -

/// Moves the files of www to `target` (a path ending with "/www"). The server must be stopped.
/// The former files are only put aside once their copy was compared with them.
final class Mover {
    struct Failure: Error { let text: String }
    let root: String, www: String, source: String, target: String
    private(set) var total: Int64 = 0
    private var copy: Process?, cancelled = false, freeBefore: Int64 = 0
    private let files = FileManager.default
    private(set) var leftover: String?                  // former files, to be put in the Trash

    init(root: String, target: String) {
        self.root = root
        www = root + "/www"
        source = Location.real(root + "/www")
        self.target = target
    }

    /// 'www' returns to the folder of the application, where it is a link
    private var back: Bool { target == www && Location.linkTarget(www) != nil }
    /// The target already holds the files of a Bol Processor: they can be used in place of the present ones
    var occupied: Bool { !back && Location.holdsInterface(target) }

    static func target(in folder: String) -> String {
        let name = (folder as NSString).lastPathComponent
        if name == "www" { return folder }
        return (folder == "/" ? "" : folder) + (name == "BolProcessor" ? "/www" : "/BolProcessor/www")
    }

    /// Reason to refuse the target, nil if it is possible
    func refusal() -> String? {
        if back { return access(root, W_OK) == 0 ? nil : "You can't write in this place:\n\(root)" }
        let place = existingParent(target), end = Location.real(place) + target.dropFirst(place.count)
        if end == source { return "The folder ‘www’ is already there." }
        if end.hasPrefix(source + "/") { return "This place is inside the folder ‘www’ itself." }
        if access(place, W_OK) != 0 {
            return "You can't write in this place:\n\(place)\n\n" + (errno == EROFS ? "The disk is read-only for MacOS." : "Choose another one.")
        }
        if !Location.holdsInterface(target), let content = try? files.contentsOfDirectory(atPath: target), content.contains(where: { $0 != ".DS_Store" }) {
            return "This folder already exists and is not empty:\n\(target)"
        }
        return nil
    }

    private func existingParent(_ path: String) -> String {
        var p = path
        while !files.fileExists(atPath: p) { p = (p as NSString).deletingLastPathComponent }
        return p
    }

    private func device(_ path: String) -> dev_t { var s = stat(); return stat(path, &s) == 0 ? s.st_dev : -1 }
    private func disk(_ path: String) -> (free: Int64, type: String) {
        var s = statfs()
        guard statfs(path, &s) == 0 else { return (0, "") }
        let type = withUnsafeBytes(of: &s.f_fstypename) { String(decoding: $0.prefix { $0 != 0 }, as: UTF8.self) }
        return (Int64(s.f_bavail) * Int64(s.f_bsize), type)
    }
    private func check(_ result: Int32, _ what: String) throws {
        if result != 0 { throw Failure(text: "\(what): \(String(cString: strerror(errno)))") }
    }

    var progress: Double { total == 0 ? 0 : min(1, max(0, Double(freeBefore - disk(existingParent(target)).free) / Double(total))) }
    func cancel() { cancelled = true; copy?.terminate() }

    /// Files of a folder: size of each one, target of links. "._" files are made by MacOS on disks of other formats.
    private func list(_ folder: String) -> [String: String] {
        var result: [String: String] = [:]
        guard let all = files.enumerator(atPath: folder) else { return result }
        for case let name as String in all {
            let last = (name as NSString).lastPathComponent
            if last.hasPrefix("._") || last == ".DS_Store" { continue }
            var s = stat()
            guard lstat(folder + "/" + name, &s) == 0 else { result[name] = "?"; continue }
            switch s.st_mode & S_IFMT {
            case S_IFDIR: result[name] = "folder"
            case S_IFLNK: result[name] = "link " + ((try? files.destinationOfSymbolicLink(atPath: folder + "/" + name)) ?? "")
            default: result[name] = String(s.st_size)
            }
        }
        return result
    }

    private func dated(_ path: String) -> String {
        let f = DateFormatter()
        f.locale = Locale(identifier: "en_US_POSIX")
        f.dateFormat = "yyyy-MM-dd HH.mm.ss"
        return path + " (before " + f.string(from: Date()) + ")"
    }

    /// Makes `www` lead to the target, whatever it was (folder or link)
    private func link() throws {
        let new = www + ".new"
        unlink(new)
        try check(symlink(target, new), "The link to the new place could not be made in \(root)")
        if Location.linkTarget(www) != nil || !files.fileExists(atPath: www) { try check(rename(new, www), www); return }
        let aside = dated(www)
        do { try check(rename(www, aside), www) } catch { unlink(new); throw error }
        if rename(new, www) != 0 { let e = errno; rename(aside, www); unlink(new); errno = e; try check(-1, www) }
        leftover = aside
    }

    /// The target already holds the files of a Bol Processor: they are used, and the former ones are kept
    func adopt() throws {
        try link()
    }

    func move() throws {
        let parent = (target as NSString).deletingLastPathComponent
        try files.createDirectory(atPath: parent, withIntermediateDirectories: true)
        let back = self.back                            // the link is replaced by the files themselves
        if !back && files.fileExists(atPath: target) { try? files.removeItem(atPath: target + "/.DS_Store"); try check(rmdir(target), target) }

        if device(source) == device(parent) {           // same disk: nothing to copy
            if back {
                let link = Location.linkTarget(www)!
                try check(unlink(www), www)
                if rename(source, www) != 0 { let e = errno; symlink(link, www); errno = e; try check(-1, source) }
            }
            else {
                try check(rename(source, target), source)
                do { try link() } catch { rename(target, source); throw error }
            }
            return
        }

        let partial = target + ".copying"
        if files.fileExists(atPath: partial) { try files.removeItem(atPath: partial) }
        let before = list(source)
        total = before.values.reduce(0) { $0 + (Int64($1) ?? 0) }
        let room = disk(parent)
        freeBefore = room.free
        let needed = total + Int64(before.count) * 4096 + 100_000_000
        if room.free < needed {
            let f = ByteCountFormatter()
            rmdir(parent)                               // if it was made above
            throw Failure(text: "There is not enough room on this disk: \(f.string(fromByteCount: needed)) needed, \(f.string(fromByteCount: room.free)) available.")
        }
        do {
            let p = Process(), errors = Pipe()
            p.executableURL = URL(fileURLWithPath: "/usr/bin/ditto")
            // Attributes of files would become "._" files on a disk of another format (exFAT...)
            p.arguments = (["apfs", "hfs"].contains(room.type) ? [] : ["--norsrc", "--noextattr", "--noacl"]) + [source, partial]
            p.standardError = errors
            if cancelled { throw Failure(text: "") }
            copy = p
            try p.run()
            let text = String(decoding: errors.fileHandleForReading.readDataToEndOfFile(), as: UTF8.self)
            p.waitUntilExit()
            if cancelled { throw Failure(text: "") }
            if p.terminationStatus != 0 { throw Failure(text: "The files could not be copied.\n" + text.split(separator: "\n").suffix(4).joined(separator: "\n")) }
            let after = list(partial)
            if let wrong = before.first(where: { after[$0.key] != $0.value })?.key { throw Failure(text: "This file was not copied correctly:\n\(wrong)") }
            if cancelled { throw Failure(text: "") }
            if back {
                let link = Location.linkTarget(www)!
                try check(unlink(www), www)
                if rename(partial, www) != 0 { let e = errno; symlink(link, www); errno = e; try check(-1, www) }
            }
            else {
                try check(rename(partial, target), target)
                do { try link() } catch { rename(target, partial); throw error }
            }
        }
        catch { try? files.removeItem(atPath: partial); rmdir(parent); throw error }
        if leftover == nil {                            // the former place was already outside the folder of the application
            let aside = dated(source)
            leftover = rename(source, aside) == 0 ? aside : source
        }
    }
}

/// Window shown while the files are copied
final class MoveWindow: NSObject {
    private let panel = NSPanel(contentRect: NSRect(x: 0, y: 0, width: 460, height: 120), styleMask: [.titled], backing: .buffered, defer: false)
    private let bar = NSProgressIndicator(frame: NSRect(x: 20, y: 56, width: 420, height: 20))
    private let mover: Mover
    private var timer: Timer?

    init(_ mover: Mover) {
        self.mover = mover
        super.init()
        panel.title = "Bol Processor"
        panel.isReleasedWhenClosed = false
        panel.hidesOnDeactivate = false
        let label = NSTextField(labelWithString: "Moving ‘www’ to \(mover.target)")
        label.frame = NSRect(x: 20, y: 84, width: 420, height: 18)
        label.lineBreakMode = .byTruncatingMiddle
        let button = NSButton(title: "Cancel", target: self, action: #selector(cancel(_:)))
        button.frame = NSRect(x: 350, y: 14, width: 96, height: 32)
        bar.isIndeterminate = true
        bar.maxValue = 1
        bar.startAnimation(nil)
        [label, bar, button].forEach { panel.contentView!.addSubview($0) }
        panel.center()
        panel.makeKeyAndOrderFront(nil)
        timer = Timer.scheduledTimer(withTimeInterval: 0.5, repeats: true) { [weak self] _ in
            guard let self = self, self.mover.total > 0 else { return }
            self.bar.isIndeterminate = false
            self.bar.doubleValue = self.mover.progress
        }
    }
    @objc private func cancel(_ sender: NSButton) { sender.isEnabled = false; mover.cancel() }
    func close() { timer?.invalidate(); panel.orderOut(nil) }
}
