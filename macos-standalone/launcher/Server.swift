/*  Server.swift
    Web server of BolProcessor.app: the Apache and the PHP-FPM of the application, run as the user.
    Not the Apache of MacOS, which does not get the permissions given to the application (see build-apache.sh).
    Copyright (c) 2026 by Bernard Bel and contributors
    Part of the Bol Processor (https://bolprocessor.org), BSD licence (License.txt at the root of the distribution).
    2026-12-15 - by Claude
*/
import Foundation
import Darwin

struct ServerError: Error { let text: String }

final class Server {
    static let firstPort = 50000, portTries = 100
    static let marker = "BOLPROCESSOR_FOLDER"        // environment variable inherited by every program started by the pages
    /// Programs ended with the application: they hold ports or audio devices that the next start needs.
    /// Others (the terminal of the AI agent, the robots) are left running.
    static let ended = ["httpd", "php-fpm", "bp", "csound", "scsynth", "sclang"]

    let root: String                // folder holding www, logs and tmp
    let runtime: String             // Contents/Resources/runtime of the application
    private var httpd: String { runtime + "/httpd/httpd" }
    private(set) var port = 0
    private var apache: Process?, php: Process?
    private var stopping = false, restarts = 0
    private let socket: String
    private var log: FileHandle?
    private var lock: Int32 = -1

    init(root: String, runtime: String) {
        self.root = root
        self.runtime = runtime
        // The path of a socket has 104 characters at most, so it can't be in the folder of the application
        socket = NSTemporaryDirectory() + "bp-php-\(getpid()).sock"
        for folder in ["logs", "tmp"] {
            try? FileManager.default.createDirectory(atPath: root + "/" + folder, withIntermediateDirectories: true)
        }
        FileManager.default.createFile(atPath: root + "/logs/launcher.txt.new", contents: nil)
    }

    /// One copy of the application per folder. False if another one is running.
    func takeLock() -> Bool {
        lock = open(root + "/logs/launcher.lock", O_CREAT | O_RDWR | O_CLOEXEC, 0o644)
        if lock >= 0 && flock(lock, LOCK_EX | LOCK_NB) != 0 && errno == EWOULDBLOCK { return false }
        rename(root + "/logs/launcher.txt.new", root + "/logs/launcher.txt")
        log = FileHandle(forWritingAtPath: root + "/logs/launcher.txt")
        note("Bol Processor standalone, folder \(root)")
        return true
    }

    func note(_ text: String) {
        let f = DateFormatter()
        f.locale = Locale(identifier: "en_US_POSIX")
        f.dateFormat = "yyyy-MM-dd HH:mm:ss"
        log?.write((f.string(from: Date()) + " " + text + "\n").data(using: .utf8)!)
    }

    // MARK: start

    /// Starts both programs and waits until a PHP page is answered. Not called from the main thread.
    func start() throws {
        guard FileManager.default.isExecutableFile(atPath: httpd) else {
            throw ServerError(text: "The web server of the application was not found: \(httpd)")
        }
        endPrograms()                                // those of a former run that crashed
        port = readPort()
        if port != 0 { for _ in 0..<20 where !portFree(port) { usleep(100_000) } }       // an Apache just ended may still hold it
        if port == 0 || !portFree(port) {
            port = (Server.firstPort..<Server.firstPort + Server.portTries).first(where: portFree) ?? 0
        }
        if port == 0 { throw ServerError(text: "No free port was found from \(Server.firstPort) on.") }
        // The same port is used next time, so that the pages find what they stored in the browser
        try? "\(port)\n".write(toFile: root + "/logs/port.txt", atomically: true, encoding: .utf8)
        note("Port \(port)")
        try configure("httpd.conf"); try configure("php-fpm.conf"); try configure("php.ini")
        try startPHP()
        for _ in 0..<50 where !FileManager.default.fileExists(atPath: socket) { usleep(50_000) }
        try startApache()
        for _ in 0..<300 {                           // 60 s
            if answers() { note("The server answers"); return }
            if apache?.isRunning != true || php?.isRunning != true { break }
            usleep(200_000)
        }
        note("The server did not answer")
        throw ServerError(text: "The web server did not start.\n\n" + tail("logs/httpd_console.txt") + tail("logs/apache_error.log")
            + tail("logs/php-fpm.log") + "\nDetails are in \(root)/logs")
    }

    private func configure(_ name: String) throws {
        let source = runtime + "/conf/" + name + ".in", target = root + "/tmp/" + name
        guard var text = try? String(contentsOfFile: source, encoding: .utf8) else { throw ServerError(text: "Missing file: \(source)") }
        for (key, value) in ["@ROOT@": root, "@PORT@": String(port), "@SOCKET@": socket,
                             "@RUNTIME@": runtime, "@TIMEZONE@": TimeZone.current.identifier] {
            text = text.replacingOccurrences(of: key, with: value)
        }
        do { try text.write(toFile: target, atomically: true, encoding: .utf8) }
        catch { throw ServerError(text: "This file could not be written: \(target)\n\nThe folder of the Bol Processor must belong to you.") }
    }

    private func environment() -> [String: String] {
        var e = ProcessInfo.processInfo.environment
        for name in e.keys where name.hasPrefix("__CF") || name.hasPrefix("XPC_") || name.hasPrefix("DYLD_") || name.hasPrefix("LC_") { e[name] = nil }
        // An application started from the Finder gets a short PATH: the usual places of Csound and of Homebrew are added
        var path = (e["PATH"] ?? "/usr/bin:/bin:/usr/sbin:/sbin").split(separator: ":").map(String.init)
        for folder in ["/usr/local/bin", "/opt/homebrew/bin"] where !path.contains(folder) { path.append(folder) }
        e["PATH"] = path.joined(separator: ":")
        e["LANG"] = "en_US.UTF-8"                    // UTF-8 file names in commands, and decimal points
        e["PHP_INI_SCAN_DIR"] = ""                   // not the php.ini files of a PHP installed by Homebrew
        // PHP-FPM makes pages in copies of its process (fork). When one looks up an Internet address, MacOS starts Objective-C code
        // in it and ends it with the signal ABRT: the page was white.
        e["OBJC_DISABLE_INITIALIZE_FORK_SAFETY"] = "YES"
        e["BOLPROCESSOR_STANDALONE"] = "macos"
        e[Server.marker] = root
        return e
    }

    private func launch(_ program: String, _ arguments: [String], output: String) throws -> Process {
        if stopping { throw ServerError(text: "The application is quitting.") }
        let p = Process()
        p.executableURL = URL(fileURLWithPath: program)
        p.arguments = arguments
        p.environment = environment()
        p.currentDirectoryURL = URL(fileURLWithPath: root + "/www")
        p.qualityOfService = .userInitiated
        let path = root + "/logs/" + output
        FileManager.default.createFile(atPath: path, contents: nil)
        let out = FileHandle(forWritingAtPath: path)
        p.standardInput = FileHandle.nullDevice
        p.standardOutput = out ?? FileHandle.nullDevice
        p.standardError = out ?? FileHandle.nullDevice
        p.terminationHandler = { [weak self] process in DispatchQueue.main.async { self?.ended(process) } }
        do { try p.run() } catch { throw ServerError(text: "This program could not be started: \(program)\n\(error.localizedDescription)") }
        note("\((program as NSString).lastPathComponent) started (process \(p.processIdentifier))")
        return p
    }

    private func startPHP() throws {
        unlink(socket)
        php = try launch(runtime + "/php/php-fpm", ["--nodaemonize", "--php-ini", root + "/tmp/php.ini", "--fpm-config", root + "/tmp/php-fpm.conf"],
                         output: "php-fpm_console.txt")
    }

    private func startApache() throws {
        unlink(root + "/logs/httpd.pid")
        apache = try launch(httpd, ["-D", "FOREGROUND", "-f", root + "/tmp/httpd.conf"], output: "httpd_console.txt")
    }

    /// Apache or PHP ended by itself: it is started again, 3 times at most
    private func ended(_ process: Process) {
        guard !stopping, process === apache || process === php, answered else { return }
        note("\(process === apache ? "Apache" : "PHP") ended unexpectedly (status \(process.terminationStatus))")
        guard restarts < 3 else { return }
        restarts += 1
        let isApache = process === apache
        DispatchQueue.global(qos: .userInitiated).async {
            if isApache { self.endPrograms(["httpd"]) }        // its worker process goes on alone, holding the port
            DispatchQueue.main.async {
                if self.stopping { return }
                if isApache { try? self.startApache() } else { try? self.startPHP() }
            }
        }
    }
    private var answered = false

    // MARK: stop

    func stop() {
        stopping = true
        note("Stopping")
        for p in [apache, php] where p?.isRunning == true { p!.terminate() }
        for _ in 0..<30 {
            if apache?.isRunning != true && php?.isRunning != true { break }
            usleep(100_000)
        }
        endPrograms()
        unlink(socket)
        note("Done")
    }

    /// Ends the programs of `ended` started by this folder: they have its path in their arguments or their environment
    private func endPrograms(_ names: [String] = Server.ended) {
        var pids = [pid_t](repeating: 0, count: 8192)
        let count = Int(proc_listallpids(&pids, Int32(pids.count * MemoryLayout<pid_t>.size)))
        var left: [pid_t] = []
        let console = Location.real(root + "/www") + "/bp"           // www may be a link
        for pid in pids.prefix(max(0, min(count, pids.count))) where pid > 1 && pid != getpid() {
            var buffer = [CChar](repeating: 0, count: 4 * Int(MAXPATHLEN))
            guard proc_pidpath(pid, &buffer, UInt32(buffer.count)) > 0 else { continue }
            let path = String(cString: buffer), name = (path as NSString).lastPathComponent
            guard names.contains(name), path == console || path == runtime + "/php/php-fpm" || belongs(pid) else { continue }
            note("Ending \(name) (process \(pid))")
            kill(pid, SIGTERM)
            left.append(pid)
        }
        for _ in 0..<15 where left.contains(where: { kill($0, 0) == 0 }) { usleep(100_000) }
        for pid in left where kill(pid, 0) == 0 { kill(pid, SIGKILL); usleep(50_000) }
    }

    private func belongs(_ pid: pid_t) -> Bool {
        var mib = [CTL_KERN, KERN_PROCARGS2, pid], size = 0
        guard sysctl(&mib, 3, nil, &size, nil, 0) == 0, size > 0 else { return false }
        var data = [UInt8](repeating: 0, count: size)
        guard sysctl(&mib, 3, &data, &size, nil, 0) == 0 else { return false }
        for part in data.prefix(size).split(separator: 0) {
            let text = String(decoding: part, as: UTF8.self)
            if text == Server.marker + "=" + root || text == root + "/tmp/httpd.conf" { return true }
        }
        return false
    }

    // MARK: network

    private func address(_ port: Int) -> sockaddr_in {
        var a = sockaddr_in()
        a.sin_len = UInt8(MemoryLayout<sockaddr_in>.size)
        a.sin_family = sa_family_t(AF_INET)
        a.sin_port = in_port_t(port).bigEndian
        a.sin_addr.s_addr = inet_addr("127.0.0.1")
        return a
    }

    private func portFree(_ port: Int) -> Bool {
        let s = Darwin.socket(AF_INET, SOCK_STREAM, 0)
        guard s >= 0 else { return false }
        defer { close(s) }
        var yes: Int32 = 1                           // as Apache does: connections of the former run are not in the way
        setsockopt(s, SOL_SOCKET, SO_REUSEADDR, &yes, socklen_t(MemoryLayout<Int32>.size))
        var a = address(port)
        return withUnsafePointer(to: &a) { $0.withMemoryRebound(to: sockaddr.self, capacity: 1) {
            bind(s, $0, socklen_t(MemoryLayout<sockaddr_in>.size)) == 0 } }
    }

    /// True if www/index.php answers (a redirection): an error 5xx means that PHP is not ready
    private func answers() -> Bool {
        let s = Darwin.socket(AF_INET, SOCK_STREAM, 0)
        guard s >= 0 else { return false }
        defer { close(s) }
        var limit = timeval(tv_sec: 5, tv_usec: 0), yes: Int32 = 1
        setsockopt(s, SOL_SOCKET, SO_RCVTIMEO, &limit, socklen_t(MemoryLayout<timeval>.size))
        setsockopt(s, SOL_SOCKET, SO_NOSIGPIPE, &yes, socklen_t(MemoryLayout<Int32>.size))
        var a = address(port)
        let connected = withUnsafePointer(to: &a) { $0.withMemoryRebound(to: sockaddr.self, capacity: 1) {
            connect(s, $0, socklen_t(MemoryLayout<sockaddr_in>.size)) == 0 } }
        guard connected else { return false }
        let request = "HEAD /index.php HTTP/1.0\r\nHost: 127.0.0.1\r\n\r\n"
        guard send(s, request, request.utf8.count, 0) > 0 else { return false }
        var answer = [UInt8](repeating: 0, count: 12)
        guard recv(s, &answer, 12, MSG_WAITALL) == 12 else { return false }
        let text = String(decoding: answer, as: UTF8.self)        // "HTTP/1.1 301"
        answered = text.hasPrefix("HTTP/") && (text.hasSuffix("301") || text.hasSuffix("302") || text.hasSuffix("200"))
        return answered
    }

    private func readPort() -> Int {
        let text = (try? String(contentsOfFile: root + "/logs/port.txt", encoding: .utf8)) ?? ""
        let port = Int(text.trimmingCharacters(in: .whitespacesAndNewlines)) ?? 0
        return port > 1024 && port < 65536 ? port : 0
    }

    private func tail(_ name: String) -> String {
        guard let text = try? String(contentsOfFile: root + "/" + name, encoding: .utf8) else { return "" }
        return text.split(separator: "\n").suffix(4).map { $0 + "\n" }.joined()
    }
}
