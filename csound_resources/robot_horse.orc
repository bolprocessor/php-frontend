; robot_horse.orc (2026-11-29)
; Sounds of the galloping horse of "osc_resources/horse.py", played by "-gr.robot_horse" in real-time OSC.
; The instruments are the joints of "-cs.Horse". With the output "Real-time OSC", the console sends each
; movement to the horse (OSC) and also, when "Sounds with real-time Csound" is checked on the project page,
; its score line to a real-time Csound server running this orchestra (option --osc-csound of the console).
;   The console sends only the lines of the instruments defined here (option --osc-csound-instr, given by produce.php).
; Joints 1, 2, 5, 7, 9, 11, 13 and 14 are defined as silent instruments, so that a Csound score of the grammar
; (output "Csound score") is rendered without errors.
;
; Each score line is a movement of a joint: "i6 0.250 0.050 783.991 28.7 0 0" moves the near front knee (instrument 6)
; from 28.7 to 0 degrees in 50 ms. p4 is not a pitch for the horse, which ignores it: it is the pitch
; of the sound of this part of the body, set in the scores of the prototypes of "-so.robot_horse".
;
;   6  foreleftknee    }  a hoofbeat when the knee (or hock) straightens: its angle goes below
;   8  forerightknee   }  giHoofAngle degrees, at the moment the hoof meets the ground (four beats in a walk,
;  10  hindlefthock    }  two in a trot, three in a canter, four and a moment in the air in a gallop).
;  12  hindrighthock   }  It is louder when the leg moves faster. Pitch p4: G5, E5, C5 and A4.
;   3  head               bells of the bridle when the head moves fast (toss), and a whinny when it shakes (neigh). Pitch p4 = A5.
;   4  tail               a swish of the tail, louder when it moves faster. p4 (A6) is the centre of the noise band.
;
; Front legs are heard on the right, hind legs on the left (the horse faces right on the screen).
; The volume of each joint may be controlled in real time by a MIDI controller (2026-12-12): with a line
; "IN Volume instrument 6 = controller #48 channel 1" in the interaction file of the project, the console sets
; the control channel "bp_gain_6", which the hoofbeats of joint 6 follow (opcode bp_gain). The sounds scheduled
; by a joint (Hoof, Bells, Bell, Whinny) receive its number in their last field. In the same way, "IN Pan instrument N = ..."
; moves the sounds of joint N (channel "bp_pan_N", opcode bp_livepan) and "IN Reverb instrument N = ..." changes their
; reverb send (channel "bp_reverb_N", multiplier, opcode bp_live).
; Only opcodes of the Csound core are used.

sr = 44100
ksmps = 16
nchnls = 2
0dbfs = 1.0

giHoofSound  = 1	; 1 = wooden hoofs on a hard road (clip-clop), 2 = tuned drums (two octaves lower)
giHoofAngle  = 10	; degrees: a knee or hock straightening below this angle is a hoofbeat
giVolume     = 0.8	; overall volume
giLastWhinny init -10	; date of the last whinny (seconds), so that a shaking head makes one whinny

gaReverbL init 0
gaReverbR init 0

schedule "HorseReverb", 0, -1, 0.55, 9000, 0.18

; Gain of an instrument (p1) set in real time by BP3: when an interaction file ("-in") contains
; "IN Volume instrument N = controller #C channel M", BP3 sets the control channel "bp_gain_N"
; whenever the controller moves, so that it acts at once as a fader, also on the notes sounding
; (1 leaves the level unchanged). Before BP3 has set it, the channel does not exist and the gain is 1.
opcode bp_gain, k, i
iinstr  xin
Sname   sprintf  "bp_gain_%d", int(iinstr)
itype, imode, ictltype, idflt, imin, imax  chnparams  Sname
if itype == 0 then
kgain   = 1
else
igain   chnget   Sname       ; value when the note starts
ktarget chnget   Sname
kgain   init     igain
icoef   =        1 - exp(-log(2) * ksmps / (0.03 * sr))
kgain   =        kgain + (ktarget - kgain) * icoef   ; smoothed (half-time 30 ms) from the value at the start of the note
endif
xout    kgain
endop

; Pan and reverb send of a joint set in real time by BP3 ("IN Pan instrument N", "IN Reverb instrument N"): control channel
; "bp_pan_N" (-1 to 1, 0 = unchanged) or "bp_reverb_N" (multiplier, 1 = unchanged). A channel that BP3 has not set
; does not exist, and bp_live gives the default value.
opcode bp_live, k, Sii
Sparam, iinstr, idefault  xin
Sname   sprintf  "bp_%s_%d", Sparam, int(iinstr)
itype, imode, ictltype, idflt, imin, imax  chnparams  Sname
if itype == 0 then
kval    = idefault
else
ival    chnget   Sname       ; value when the note starts
ktarget chnget   Sname
kval    init     ival
icoef   =        1 - exp(-log(2) * ksmps / (0.03 * sr))
kval    =        kval + (ktarget - kval) * icoef   ; smoothed (half-time 30 ms) from the value at the start of the note
endif
xout    kval
endop

; Position (0 = left, 1 = right) moved by "bp_pan_N": towards the left if c < 0, towards the right otherwise
opcode bp_livepan, k, ki
kpan, iinstr  xin
kc      bp_live  "pan", iinstr, 0
if kc < 0 then
kpan    = kpan * (1 + kc)
else
kpan    = kpan + (1 - kpan) * kc
endif
xout    kpan
endop

; -- Joints sent by the console --

; Knees and hocks: a hoofbeat when the angle (p5 -> p6) goes below giHoofAngle
instr 6, 8, 10, 12
istart = p5
iend = p6
itable = p7	; table of a continuous movement: not used, start and end are enough
if istart > giHoofAngle && iend <= giHoofAngle && p3 > 0 then
	idelay = p3 * (istart - giHoofAngle) / (istart - iend)	; when the angle crosses the threshold in this movement
	ispeed = (istart - iend) / p3	; degrees per second: 250 (walk) to 1000 (gallop)
	iamp = 0.35 + 0.65 * (ispeed > 900 ? 1 : ispeed / 900)
	ipan = (p1 < 9.5 ? 0.68 : 0.32)	; front legs on the right
	schedule "Hoof", idelay, 1, p4, iamp, ipan, p1	; p1: the joint, whose volume the hoofbeat follows
endif
turnoff
endin

; Head: bells when it moves fast, a whinny when it shakes
instr 3
itable = p7
ispeed = abs(p6 - p5) / (p3 > 0.001 ? p3 : 0.001)
if ispeed > 60 then
	iamp = ispeed > 200 ? 1 : ispeed / 200
	schedule "Bells", 0, 1.2, p4, iamp, p1
endif
inow times
if p3 <= 0.15 && abs(p6 - p5) >= 10 && inow - giLastWhinny > 2 then
	giLastWhinny = inow
	schedule "Whinny", 0, 1.4, p4, p1
endif
turnoff
endin

; Tail: a swish, its band following the angle
instr 4
itable = p7
ispeed = abs(p6 - p5) / (p3 > 0.001 ? p3 : 0.001)
if ispeed < 20 then
	turnoff
endif
iamp = 0.5 * (ispeed > 320 ? 1 : ispeed / 320) * giVolume
kmix bp_gain p1	; volume controlled in real time
kangle line p5, p3, p6
kenv linseg 0, p3 * 0.4, 1, p3 * 0.6, 0
anoise rand 1
kcentre = p4 * (0.7 + abs(kangle) / 120)
afilt butterbp anoise, kcentre, kcentre * 0.9
afilt butterhp afilt, 500
aout = afilt * kenv * iamp * kmix
kpan bp_livepan 0.55, p1	; pan and reverb controlled in real time
kverb bp_live "reverb", p1, 1
out aout * (1 - kpan), aout * kpan
gaReverbL = gaReverbL + aout * 0.3 * kverb
gaReverbR = gaReverbR + aout * 0.3 * kverb
endin

; Joints making no sound: body, neck, upper legs, lift and pace
instr 1, 2, 5, 7, 9, 11, 13, 14
itable = p7
turnoff
endin

; -- Sounds scheduled by the joints --

; A hoofbeat. p4 pitch (Hz), p5 amplitude 0-1, p6 position (0 = left, 1 = right), p7 joint
instr Hoof
ifreq = p4
iamp = p5 * giVolume
ipan = p6
kmix bp_gain p7	; volume of the joint, controlled in real time
if giHoofSound == 2 goto drum
	; Wood: a short click exciting three modes, like coconut shells, and the thud of the hoof on the ground
	p3 = 0.35
	aexc rand 1
	aexc = aexc * expseg:a(1, 0.004, 0.001, 0.01, 0.0001)
	a1 mode aexc, ifreq, 45
	a2 mode aexc, ifreq * 2.31, 30
	a3 mode aexc, ifreq * 4.07, 20
	athud oscili 1, expseg:k(150, 0.05, 70)
	athud = athud * expseg:a(1, 0.07, 0.001)
	aout = (a1 * 0.5 + a2 * 0.3 + a3 * 0.15) * 1.0 + athud * 0.4
	goto output
drum:
	; Drum: a membrane, two octaves below, whose pitch falls after the stroke
	p3 = 0.6
	ifreq = ifreq / 4
	kpitch expseg ifreq * 1.6, 0.025, ifreq, 0.5, ifreq * 0.92
	askin oscili 1, kpitch
	askin = askin * expseg:a(1, 0.45, 0.001)
	anoise rand 1
	anoise butterbp anoise, ifreq * 3, ifreq * 2
	anoise = anoise * expseg:a(1, 0.03, 0.001)
	aout = askin * 0.9 + anoise * 0.45
output:
	aout = aout * iamp * kmix * linseg:a(1, p3 - 0.02, 1, 0.02, 0)
	kpan bp_livepan ipan, p7	; pan and reverb of the joint, controlled in real time
	kverb bp_live "reverb", p7, 1
	out aout * (1 - kpan), aout * kpan
	gaReverbL = gaReverbL + aout * 0.25 * kverb
	gaReverbR = gaReverbR + aout * 0.25 * kverb
endin

; Bells of the bridle: three small bells struck at slightly different moments. p4 pitch, p5 amplitude, p6 joint
instr Bells
ibell = 0
while ibell < 3 do
	schedule "Bell", random:i(0, 0.06) + ibell * 0.03, 0.9, p4 * (2.5 + random:i(-0.06, 0.06) + ibell * 0.37), p5 * random:i(0.5, 1), p6
	ibell += 1
od
turnoff
endin

instr Bell
ifreq = p4
iamp = p5 * 0.22 * giVolume
kmix bp_gain p6	; volume of the head, controlled in real time
a1 oscili 1, ifreq
a2 oscili 0.6, ifreq * 2.76
a3 oscili 0.4, ifreq * 5.40
a4 oscili 0.25, ifreq * 8.93
aenv expseg 1, p3, 0.001
aout = (a1 * expseg:a(1, p3, 0.01) + a2 * expseg:a(1, p3 * 0.6, 0.001) + a3 * expseg:a(1, p3 * 0.3, 0.001) + a4 * expseg:a(1, p3 * 0.15, 0.001)) * aenv * iamp
aout = aout * kmix * linseg:a(0, 0.002, 1)
ipan = random(0.55, 0.85)	; the head is in front
kpan bp_livepan ipan, p6	; pan and reverb of the head, controlled in real time
kverb bp_live "reverb", p6, 1
out aout * (1 - kpan), aout * kpan
gaReverbL = gaReverbL + aout * 0.4 * kverb
gaReverbR = gaReverbR + aout * 0.4 * kverb
endin

; A whinny: a buzzing voice rising then falling, with the trill of a neigh. p4 pitch of the head (880 Hz: a whinny around 1 kHz), p5 joint
instr Whinny
kmix bp_gain p5	; volume of the head, controlled in real time
iratio = p4 / 880
kpitch expseg 700 * iratio, 0.12, 1150 * iratio, 0.25, 1050 * iratio, 0.65, 620 * iratio, 0.38, 420 * iratio
ktrillrate linseg 9, p3, 17
ktrill oscili 1, ktrillrate
kvibrato = 1 + 0.035 * ktrill
asrc vco2 1, kpitch * kvibrato
atrem = 0.6 + 0.4 * ktrill
aenv linseg 0, 0.06, 1, p3 - 0.5, 0.8, 0.44, 0
af1 butterbp asrc, 1000 * iratio, 300
af2 butterbp asrc, 2300 * iratio, 500
af3 butterbp asrc, 3600 * iratio, 800
aout = (af1 + af2 * 0.6 + af3 * 0.3) * aenv * atrem * 1.1 * giVolume * kmix
kpan bp_livepan 0.7, p5	; pan and reverb of the head, controlled in real time
kverb bp_live "reverb", p5, 1
out aout * (1 - kpan), aout * kpan
gaReverbL = gaReverbL + aout * 0.35 * kverb
gaReverbR = gaReverbR + aout * 0.35 * kverb
endin

; -- Effect (named, defined last so that it runs after the sounds in each cycle) --

instr HorseReverb
ifeedback = p4
icutoff = p5
iwet = p6
al, ar reverbsc gaReverbL, gaReverbR, ifeedback, icutoff
gaReverbL = 0
gaReverbR = 0
out al * iwet, ar * iwet
endin
