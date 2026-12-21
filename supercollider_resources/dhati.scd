// Bol Processor BP3: SynthDefs of "-sc.dhati" (demo: spoken bols), the same instruments as "dhati.orc"
//    reed        _ins(1)   lahra (melody played over the qa'ida), soft reed
//    bol_dha     _ins(11)  \
//    bol_ti      _ins(12)   |
//    bol_ge      _ins(13)   |
//    bol_na      _ins(14)   |
//    bol_dhee    _ins(15)   |  spoken syllables: recordings of sample set 20 below, one layer per syllable,
//    bol_ra      _ins(16)   |  cut from phrases spoken by the Piper voice hi_IN-pratham-medium (licence CC BY-NC-SA 4.0).
//    bol_ki      _ins(17)   |  bol_ra is the r of "tir" (tr = ti-ra), bol_ki and bol_kit_t the two parts of "kit" (kt = ki-ta),
//    bol_ta      _ins(18)   |  bol_tir_ti the ti of "tir"; bol_ta is the dental ta (khali form of dha)
//    bol_ke      _ins(19)   |
//    bol_tee     _ins(20)   |
//    bol_tir_ti  _ins(21)   |
//    bol_kit_t   _ins(22)  /
//
// The syllables follow the prosody computed by the console (_tala() and prototypes flagged "Spoken"):
//    volenv      volume (90 = as recorded): accents on sam, tali, khali and the other matras
//    bendenv     intonation in cents: declination over the phrase, rises on the matras, fall of the last bol of a phrase
//    freq        pitch of the line (261.626 Hz = C4 = as recorded)
// The recording is resampled, as in dhati.orc: its speed follows the pitch (a voice whose pitch rises gets slightly faster).
// Nothing is time-stretched, so the consonants stay intact. A syllable longer than 95 % of its duration is shortened by a fade.
// See 0-default.scd for the arguments sent by the Bol Processor and the sample sets.
// The sound files (csound_resources/bols_pratham/) are distributed under licence CC BY-NC-SA 4.0: see the README.txt of that folder.
// How to make or change these SynthDefs: https://bolprocessor.org/speech-synthesis/
// BP_SAMPLES 20 Bols_pratham.json

(
var fxbus = 1020; // reverb bus of bp_fx (0-default.scd)
var set = 20; // sample set of the syllables (Bols_pratham.json)
var env = { |value| Env([value, value], [1]).asArray ++ (0 ! 60) }; // envelope argument, constant by default (up to 16 segments)
var stop = { |gate| EnvGen.kr(Env.asr(0, 1, 0.08), gate, doneAction: 2) }; // release when the Bol Processor stops
var live = { |name, default| var bus = name.kr(-1); Select.kr(bus >= 0, [default, In.kr(bus.max(0)).lag(0.03)]) };
var out = { |sig, send| // mono signal: volume, balance and reverb controlled in real time (IN Volume/Pan/Reverb instrument N)
	var c = live.(\panbus, 0), p = Select.kr(c < 0, [0.5 + (0.5 * c), 0.5 * (1 + c)]);
	sig = sig * live.(\gainbus, 1);
	sig = [sig * (2.sqrt * cos(p * 0.5pi)).clip(0, 1), sig * (2.sqrt * sin(p * 0.5pi)).clip(0, 1)];
	Out.ar(0, sig); Out.ar(fxbus, sig * send * live.(\revbus, 1)) };
var names = [\bol_dha, \bol_ti, \bol_ge, \bol_na, \bol_dhee, \bol_ra, \bol_ki, \bol_ta, \bol_ke, \bol_tee, \bol_tir_ti, \bol_kit_t];

names.do { |name, layer|
	SynthDef(name, { |freq = 261.626, sustain = 1, bend = 0, bend2 = 0, gate = 1|
		// Recording of this syllable: its buffer is in the table of the set (8 values per layer and key, see scrt_helpers())
		var entry = BufRd.kr(8, 1024 + set, (layer * 128) + 60, 0, 1);
		var buf = entry[0], gain = entry[6]; // gain of the map: each syllable at a peak of 1, as the normalised tables of dhati.orc
		var cents = EnvGen.kr(\bendenv.kr(env.(0)), timeScale: sustain);
		var vol = EnvGen.kr(\volenv.kr(env.(90)), timeScale: sustain);
		var transp = freq / 261.626;
		var rate = transp * (cents / 100).midiratio;
		// Length played: the natural length at the lowest rate of the line, at most 95 % of the duration
		var natural = BufDur.kr(buf) / (transp * (min(bend, bend2) / 100).midiratio);
		var play = natural.min(sustain * 0.95);
		var fade = Select.kr(play < 0.03, [0.012, play / 3]);
		var amp = EnvGen.kr(Env([1, 1, 0], [play - fade, fade]), doneAction: 2);
		var pos = Sweep.ar(0, BufSampleRate.kr(buf) * rate);
		var sig = BufRd.ar(1, buf, pos, 0, 4) * amp * gain * 0.28 * (vol.max(0) / 90).pow(1.5) * stop.(gate);
		out.(sig, 0.15);
		}).add;
	};

SynthDef(\reed, { |freq = 440, sustain = 1, vol = 64, gate = 1|
	// As instrument 1 of dhati.orc: an octave below the pitch, saw and narrow pulse through a Moog filter
	var f = freq / 2;
	var sig = Saw.ar(f) + Pulse.ar(f * 1.002, 0.3, 0.5);
	var envelope = EnvGen.kr(Env([0, 1, 0.8, 0], [0.04, max(sustain - 0.04, 0.001), 0.08]), doneAction: 2);
	sig = MoogFF.ar(sig, 1800, 0.4) * envelope * 0.07 * (vol / 64) * stop.(gate);
	sig = sig * live.(\gainbus, 1);
	Out.ar(0, [sig * 0.8, sig]); Out.ar(fxbus, [sig, sig] * 0.2 * live.(\revbus, 1));
	}).add;
)
