// Bol Processor BP3: SynthDef of the acoustic guitar for real-time SuperCollider (2026-12-22)
// It plays the instrument "guitar" of "-sc.guitar" (_ins(1) or _ins(guitar)) and instrument 7 of "-sc.0-default" (_ins(7)),
// as instrument 1 of the Csound orchestra "guitar.orc" and instrument 7 of "0-default.orc", with the same parameters:
// freq, vol, vol2 (64 = unchanged), vel (attack velocity: loudness, brightness and pluck point), pan, pan2, bend, bend2,
// and gainbus, panbus, revbus for the volume, pan and reverb controlled in real time (see 0-default.scd).
// It is also defined as "bp7", the name used for _ins(7) when no '-sc' file is given to the console.
// SynthDef names are shared by all projects: this is the only definition of "guitar" (0-default.scd uses it).
//
// The strings are excited by the impulse response of the guitar body (csound_resources/guitar.wav), sample set 3:
// BP_SAMPLES 3 Guitar_body.json

(
var fxbus = 1020; // stereo bus read by bp_fx: notes send part of their sound to it

// Common parts of the instruments, as in 0-default.scd
var pitch = { |freq, bend, bend2, sustain| freq * (Line.kr(bend, bend2, sustain) / 100).midiratio };
var stop = { |gate| EnvGen.kr(Env.asr(0, 1, 0.08), gate, doneAction: 2) }; // release when the Bol Processor stops
// Value of a control bus set in real time by the Bol Processor, or the default if the note has no bus
var live = { |name, default| var bus = name.kr(-1); Select.kr(bus >= 0, [default, In.kr(bus.max(0)).lag(0.03)]) };
// Stereo position p (0 = left, 1 = right) moved by "IN Pan instrument N": c from -1 to 1, towards the left if c < 0
var livepan = { |p| var c = live.(\panbus, 0); Select.kr(c < 0, [p + ((1 - p) * c), p * (1 + c)]) };
// Output of a stereo signal: volume and reverb send controlled in real time
var out = { |sig, send = 0.25, balance = true|
	sig = sig * live.(\gainbus, 1);
	if(balance) {
		var p = livepan.(0.5);
		sig = [sig[0] * (2.sqrt * cos(p * 0.5pi)).clip(0, 1), sig[1] * (2.sqrt * sin(p * 0.5pi)).clip(0, 1)];
		};
	Out.ar(0, sig); Out.ar(fxbus, sig * send * live.(\revbus, 1)) };
var define = { |names, graph| names.do { |name| SynthDef(name, graph).add } };

define.([\guitar, \bp7], { |freq = 440, sustain = 1, vol = 64, vol2 = 64, vel = 0, pan = 64, pan2 = 64, bend = 0, bend2 = 0, gate = 1|
	// As instrument 7 of 0-default.orc (commuted waveguide guitar of Josep M Comajuncosas, "guitar.orc"): the impulse response
	// of the guitar body (sample set 3) excites the string, modelled as in the orchestra by two waveguides: its vertical and horizontal vibrations
	// (polarisations), which decay at different rates and beat slightly. Each waveguide is a delay
	// line with feedback (CombC). In the orchestra the loop of each waveguide has a low-pass filter, so that high partials decay
	// faster: here the excitation is split into 8 bands of partials (summing exactly to it), each with its own decay time.
	var sr = SampleRate.ir;
	var v = Select.kr(vel > 0, [vol, vel]).clip(1, 127); // without velocity, the beginning volume
	var ampn = v / 127;
	var volgain = Select.kr(vel > 0, [Line.kr(vol, vol2, sustain) / v, Line.kr(vol, vol2, sustain) / 64]); // volume / 64, as in 0-default.orc
	var pluck = 0.5 * (1.05 - ampn); // pluck point (dependent on note loudness)
	var ratio = pitch.(freq, bend, bend2, sustain) / freq; // pitchbend
	// lengths of the delay lines in samples, as in the orchestra: integer + fraction (waveguide 1), integer (waveguide 2, detuned by 1.002),
	// plus the delay of the loop filter at low frequencies
	var len1 = (sr / freq) + (0.058 / 0.942);
	var len2 = (sr / (freq * 1.002)).floor + (0.053 / 0.947);
	var fr = (sr / freq).frac;
	var cuts = [1.5, 2.5, 3.5, 5.5, 8.5, 12.5, 20.5], centres = [1, 2, 3, 4.5, 7, 10.5, 16.5, 30]; // bands of partials (numbers of the partials)
	// the body response: its buffer and gain are in the table of sample set 3 (8 values per layer and key, see scrt_helpers())
	var entry = BufRd.kr(8, 1024 + 3, 60, 0, 1);
	var body = PlayBuf.ar(1, entry[0], BufRateScale.kr(entry[0])) * entry[6];
	var exc = LPF.ar(body, (ampn.squared * sr / 2).clip(20, sr * 0.45)); // low-pass filtered at low velocities
	var bands, rest, string, sig, env, p;
	exc = (exc - DelayC.ar(exc, 0.05, pluck / freq)) * 0.5; // filtering caused by the plucking point; half of it to each waveguide
	rest = exc;
	// steep filters (4 poles), otherwise the partials of a slow band leaking into a faster one would outlast its own partials
	bands = cuts.collect { |c| var low = LPF.ar(LPF.ar(rest, (c * freq).min(sr * 0.45)), (c * freq).min(sr * 0.45)); rest = rest - low; low } ++ [rest];
	string = { |len, att, pole, fd|
		bands.collect { |band, i|
			var w = (2pi * centres[i] / len).min(pi);
			var lp = (1 - pole) / (1 - (2 * pole * cos(w)) + (pole * pole)).sqrt; // loop filter at the centre of the band
			var g = att * lp * if(fd) { (1 - (2 * fr * (1 - fr) * (1 - cos(w)))).sqrt } { 1 }; // loss per period (with the fractional delay of waveguide 1)
			CombC.ar(band, 0.05, len / sr / ratio, (0.001.log / g.log) * len / sr) // 60 dB decay time
			}.sum };
	sig = string.(len1, 0.996, 0.058, true) + string.(len2, 0.97 * 0.992, 0.053, false);
	env = EnvGen.kr(Env([1, 1, 0], [sustain, 0.25]), doneAction: 2); // the string is damped within 0.25 s after the end of the note
	sig = sig * 0.5 * (6000 / 32768) * ampn * volgain * env * stop.(gate);
	p = livepan.((Line.kr(pan, pan2, sustain) / 127).clip(0, 1));
	// reverb send 0.36: as much reverb as the GlobalReverb of guitar.orc and 0-default.orc gives the guitar
	// (reverb 9.5 dB below the dry sound, measured offline with the reverb bp_fx of 0-default.scd)
	out.([sig * (2.sqrt * cos(p * 0.5pi)).clip(0, 1), sig * (2.sqrt * sin(p * 0.5pi)).clip(0, 1)], 0.36, false);
	});

nil;
)
