// Makes BolProcessor.icns from the logo of the Bol Processor (php/pict/BP3-logo.png). Only needed when the logo changes:
//     swift make_icns.swift ../php/pict/BP3-logo.png launcher/BolProcessor.icns
// The logo is drawn in the shape of MacOS icons (rounded square of 824 points in 1024), its background being extended so that the corners cut nothing.
import AppKit
import CoreImage

let arguments = CommandLine.arguments
guard arguments.count == 3, let source = CIImage(contentsOf: URL(fileURLWithPath: arguments[1])) else { print("Usage: make_icns.swift LOGO.png ICON.icns"); exit(1) }
let logo = source.cropped(to: source.extent.insetBy(dx: 3, dy: 3))       // without its thin border, but with the whole tail of the "y"
let plate = CGRect(x: 100, y: 100, width: 824, height: 824), logoSide: CGFloat = 770
let scale = logoSide / max(logo.extent.width, logo.extent.height)
let move = CGAffineTransform(translationX: 512, y: 512).scaledBy(x: scale, y: scale).translatedBy(x: -logo.extent.midX, y: -logo.extent.midY)
let extended = logo.clampedToExtent().transformed(by: move, highQualityDownsample: true).cropped(to: plate)
let context = CIContext()
guard let picture = context.createCGImage(extended, from: plate) else { exit(1) }

let folder = FileManager.default.temporaryDirectory.appendingPathComponent("BolProcessor-\(getpid()).iconset")
try FileManager.default.createDirectory(at: folder, withIntermediateDirectories: true)
for points in [16, 32, 128, 256, 512] {
    for factor in [1, 2] {
        let side = points * factor
        let canvas = CGContext(data: nil, width: side, height: side, bitsPerComponent: 8, bytesPerRow: 0, space: CGColorSpace(name: CGColorSpace.sRGB)!, bitmapInfo: CGImageAlphaInfo.premultipliedLast.rawValue)!
        canvas.interpolationQuality = .high
        canvas.scaleBy(x: CGFloat(side) / 1024, y: CGFloat(side) / 1024)
        canvas.addPath(CGPath(roundedRect: plate, cornerWidth: 185, cornerHeight: 185, transform: nil))
        canvas.clip()
        canvas.draw(picture, in: plate)
        let data = NSBitmapImageRep(cgImage: canvas.makeImage()!).representation(using: .png, properties: [:])!
        try data.write(to: folder.appendingPathComponent("icon_\(points)x\(points)\(factor == 2 ? "@2x" : "").png"))
    }
}
let tool = Process()
tool.executableURL = URL(fileURLWithPath: "/usr/bin/iconutil")
tool.arguments = ["-c", "icns", "-o", arguments[2], folder.path]
try tool.run()
tool.waitUntilExit()
try? FileManager.default.removeItem(at: folder)
exit(tool.terminationStatus)
