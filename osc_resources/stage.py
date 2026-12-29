#!/usr/bin/env python3
# Bol Processor: a simulated stage showing the lights (DMX512) sent by Art-Net or sACN, without any lamp
# See ReadMe.txt in this folder.
#
# Run:   python3 stage.py ../ctests_git/-li.stage     (window, listening to UDP port 6454 on this computer)
#        python3 stage.py ../ctests_git/-li.stage --protocol sacn     (sACN, port 5568)
#        python3 stage.py --help                      (options)
# The argument is the lights file named by the line "-li.NAME" on top of a grammar or data: it gives the names of the lamps.
# Without it, the first channels of each universe are shown as bars.
# Then play the project in real time with the console options "-li FILE --dmx 127.0.0.1", or "--dmx sacn:127.0.0.1".
# With "--dmx sacn" (multicast), start the stage with "--protocol sacn --multicast".
#
# Only the standard library of Python 3 is used (tkinter for the window).
#
# The colour of a lamp is made of its parameters red, green, blue, white and amber, multiplied by its dimmer if it has one.
# A lamp without colours is shown in white. Other parameters (pan, tilt...) are written below it.

import argparse
import re
import socket
import struct
import sys
import threading
import time

COLOURS = {"red": (1, 0, 0), "green": (0, 1, 0), "blue": (0, 0, 1), "white": (1, 1, 1), "amber": (1, 0.7, 0)}


def read_fixtures(path):
	# [(name, universe, first channel from 0, [parameters])] from the lines "Fixture NAME = universe U channel C: ..."
	fixtures = []
	with open(path, encoding="utf-8-sig") as f:
		for line in f:
			words = re.sub("[=:]", " ", line.split("//")[0]).split()
			if len(words) < 7 or [words[i].lower() for i in (0, 2, 4)] != ["fixture", "universe", "channel"]:
				continue
			try:
				fixtures.append((words[1], int(words[3]), int(words[5]) - 1, [w.lower() for w in words[6:]]))
			except ValueError:
				pass
	return fixtures


def art_dmx(packet):
	# (universe, sequence, levels) of an ArtDmx packet, or None
	if len(packet) < 18 or packet[:8] != b"Art-Net\0" or packet[8:10] != b"\x00\x50":
		return None
	length = struct.unpack(">H", packet[16:18])[0]
	if len(packet) < 18 + length:
		return None
	return packet[14] + 256 * packet[15], packet[12], packet[18:18 + length]


def sacn(packet):
	# (universe, sequence, levels) of a sACN (E1.31) data packet, or None. The packets ending a stream have no valid levels
	if len(packet) < 126 or packet[4:16] != b"ASC-E1.17\0\0\0" or packet[18:22] != b"\0\0\0\x04" or packet[40:44] != b"\0\0\0\x02":
		return None
	universe, count = struct.unpack(">H", packet[113:115])[0], struct.unpack(">H", packet[123:125])[0]
	if packet[125] != 0 or packet[112] & 0xC0 or len(packet) < 125 + count:
		return None
	return universe, packet[111], packet[126:125 + count]


class Stage:
	def __init__(self, fixtures, protocol):
		self.fixtures = fixtures
		self.decode = sacn if protocol == "sacn" else art_dmx
		# sACN has no universe 0: the Bol Processor then numbers all universes from 1
		self.shift = 1 if protocol == "sacn" and any(f[1] == 0 for f in fixtures) else 0
		self.levels = {}  # universe: bytes
		self.packets = 0
		self.last = None

	def receive(self, sock, verbose):
		start = None
		while True:
			data = self.decode(sock.recvfrom(2048)[0])
			if data is None:
				continue
			now = time.monotonic()
			start = start or now
			universe, sequence, levels = data
			if verbose:
				print("%.3f universe %d packet %d: %s" % (now - start, universe, sequence, " ".join(map(str, levels))), flush=True)
			self.levels[universe] = levels
			self.packets += 1
			self.last = now

	def level(self, universe, channel):
		levels = self.levels.get(universe + self.shift, b"")
		return levels[channel] / 255 if channel < len(levels) else 0.

	def lamp(self, fixture):
		# (colour "#rrggbb", text of the other parameters)
		name, universe, first, params = fixture
		values = {p: self.level(universe, first + i) for i, p in enumerate(params) if p != "-"}
		rgb = [0., 0., 0.]
		if any(p in COLOURS for p in values):
			for p, colour in COLOURS.items():
				for i in range(3):
					rgb[i] += values.get(p, 0.) * colour[i]
		else:
			rgb = [1., 1., 1.] if "dimmer" in values else [0., 0., 0.]
		dimmer = values.get("dimmer", 1.)
		others = ["%s %d%%" % (p, round(100 * v)) for p, v in values.items() if p not in COLOURS and p != "dimmer"]
		return "#%02x%02x%02x" % tuple(round(255 * min(1., x) * dimmer) for x in rgb), "  ".join(others)


class Window:
	WIDTH, LAMP = 760, 150

	def __init__(self, stage, port, protocol):
		import tkinter
		self.stage, self.port, self.protocol = stage, port, protocol
		self.root = tkinter.Tk()
		self.root.title("Bol Processor stage")
		rows = max(1, (len(stage.fixtures) + 4) // 5)
		self.height = 60 + rows * (self.LAMP + 40)
		self.canvas = tkinter.Canvas(self.root, width=self.WIDTH, height=self.height, background="#101014", highlightthickness=0)
		self.canvas.pack()
		self.draw()

	def draw(self):
		c, stage = self.canvas, self.stage
		c.delete("all")
		if stage.last is None:
			status = "Waiting for %s on UDP port %d" % (self.protocol, self.port)
		elif time.monotonic() - stage.last > 3:
			status = "No more packets: the lamps keep their last levels"
		else:
			status = "%d packets received" % stage.packets
		c.create_text(12, 18, anchor="w", text=status, fill="#a0a0a8", font=("Helvetica", 13))
		if stage.fixtures:
			for i, fixture in enumerate(stage.fixtures):
				x = 10 + (i % 5) * self.LAMP
				y = 45 + (i // 5) * (self.LAMP + 40)
				colour, others = stage.lamp(fixture)
				c.create_oval(x + 15, y, x + self.LAMP - 15, y + self.LAMP - 30, fill=colour, outline="#404048", width=2)
				c.create_text(x + self.LAMP / 2, y + self.LAMP - 14, text=fixture[0], fill="#e0e0e8", font=("Helvetica", 14))
				c.create_text(x + self.LAMP / 2, y + self.LAMP + 6, text=others, fill="#a0a0a8", font=("Helvetica", 11))
		else:
			for row, (universe, levels) in enumerate(sorted(stage.levels.items())):
				for i, value in enumerate(levels[:48]):
					y = 45 + (row + 1) * 90
					c.create_rectangle(12 + i * 15, y - value * 80 / 255, 24 + i * 15, y, fill="#f0c040", outline="")
		self.root.after(25, self.draw)

	def run(self):
		self.root.mainloop()


def main():
	parser = argparse.ArgumentParser(description="Lights of the Bol Processor (Art-Net or sACN) shown on a simulated stage")
	parser.add_argument("lights", nargs="?", help="lights file (-li.NAME) describing the lamps")
	parser.add_argument("--protocol", choices=["artnet", "sacn"], default="artnet", help="default artnet")
	parser.add_argument("--port", type=int, help="UDP port (default 6454 for Art-Net, 5568 for sACN)")
	parser.add_argument("--multicast", action="store_true", help="sACN sent to all receivers of the network (multicast)")
	parser.add_argument("--host", default="127.0.0.1", help="address to listen to (default 127.0.0.1; 0.0.0.0 for another computer)")
	parser.add_argument("--no-window", action="store_true", help="no window: print the packets received")
	parser.add_argument("--verbose", action="store_true", help="print the packets received")
	options = parser.parse_args()
	port = options.port or (5568 if options.protocol == "sacn" else 6454)
	protocol = "sACN" if options.protocol == "sacn" else "Art-Net"
	fixtures = []
	if options.lights:
		try:
			fixtures = read_fixtures(options.lights)
		except OSError as error:
			sys.exit("Could not read the lights file: %s" % error)
		if not fixtures:
			sys.exit("No fixture was found in %s" % options.lights)
	stage = Stage(fixtures, options.protocol)
	sock = socket.socket(socket.AF_INET, socket.SOCK_DGRAM)
	host = options.host
	if options.multicast:
		host = ""
		sock.setsockopt(socket.SOL_SOCKET, socket.SO_REUSEADDR, 1)
		if hasattr(socket, "SO_REUSEPORT"):
			sock.setsockopt(socket.SOL_SOCKET, socket.SO_REUSEPORT, 1)
	try:
		sock.bind((host, port))
	except OSError:
		sys.exit("UDP port %d is already used on %s, maybe by another stage or a lighting program such as QLC+. Close it, or choose "
			"another port with --port" % (port, host or "this computer"))
	if options.multicast:
		for universe in sorted({f[1] + stage.shift for f in fixtures} or {1}):
			group = "239.255.%d.%d" % (universe // 256, universe % 256)
			try:
				sock.setsockopt(socket.IPPROTO_IP, socket.IP_ADD_MEMBERSHIP, socket.inet_aton(group) + socket.inet_aton("0.0.0.0"))
			except OSError as error:
				sys.exit("Could not receive the multicast address %s: %s. Is this computer connected to a network?" % (group, error))
	print("Listening to %s on %s:%d" % (protocol, host or "multicast", port), flush=True)
	threading.Thread(target=stage.receive, args=(sock, options.verbose or options.no_window), daemon=True).start()
	if not options.no_window:
		try:
			import tkinter
		except ImportError as error:
			sys.exit("This Python has no tkinter for the window (%s). Install it (e.g. 'brew install python-tk' with Homebrew, "
				"'sudo apt install python3-tk' on Linux), use the Python of https://www.python.org, or run with --no-window" % error)
		if sys.platform == "darwin" and tkinter.TkVersion < 8.6:
			sys.exit("This Python uses Tk %s, whose window doesn't work on recent versions of MacOS. Use the Python of "
				"https://www.python.org (e.g. /Library/Frameworks/Python.framework/Versions/Current/bin/python3), "
				"or run with --no-window" % tkinter.TkVersion)
		Window(stage, port, protocol).run()
		return
	try:
		while True:
			time.sleep(1)
	except KeyboardInterrupt:
		pass


if __name__ == "__main__":
	main()
