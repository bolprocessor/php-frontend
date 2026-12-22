; guitar.orc
; Orchestra reduced to the acoustic guitar: commuted waveguide synthesis by Josep M Comajuncosas
; (1998-1999), adapted 2026-12-22 for the Bol Processor to be played from a score.
; Instrument 1 is the same guitar as instrument 7 of "0-default.orc", with the same fields,
; so that a score written for one plays on the other (with "_ins(guitar)" in both cases),
; with the same reverb (GlobalReverb). Its instruments are described by "-cs.guitar".
;
; The original read pitch and velocity from MIDI events (pchmidi, cpsmidi, ampmidi)
; and used a table 3 without defining it.
;
; Fields of instrument 1:
;        p2        start time
;        p3        duration
;        p4        pitch in either octave point pitch-class or cps format
;        p5, p6    beginning & end volumes (range 0-127, 64 = unchanged)
;        p7        a table number containing the volume function (or 0)
;        p8, p9    beginning & end pitchbend values (cents)
;        p10       a table number containing the pitchbend function (or 0)
;        p11       attack velocity (range 1-127): loudness, brightness and pluck point;
;                  without it, the beginning volume (p5) is used
;        p12-p14   modulation, ignored
;        p15, p16  beginning & end panoramic (range 0-127: 0 = left, 64 = centre, 127 = right)
;        p17       a table number containing the panoramic function (or 0)
;    When a table number is positive, the table is used instead of the beginning & end values.
; At the end of a note, the string is damped within 0.25 s.
; Volume, pan and reverb can be controlled in real time (see bp_gain, bp_live and bp_revsend).
;
; Effect:
;        GlobalReverb (outputs to file/speakers), as in "0-default.orc"

sr = 44100
ksmps = 10
nchnls = 2
0dbfs = 1.0

; A fixed table number is required: "ftgen 0" would give number 101, which BP3 uses
; for the first table of its scores (101, 102, ...), so a score would replace it.
giGtrBody ftgen  99998, 0, 0, 1, "guitar.wav", 0, 0, 0   ; impulse response of the guitar body (next to this file)

; -- EFFECTS BUS (global audio variables) --
; The instrument adds its output to the bus; the effect reads it, then clears it.
; The effect is a named instrument defined after the numbered one, so Csound runs it after the notes in each cycle.

gaReverbL   init    0
gaReverbR   init    0
gaRevSendL  init    0     ; reverb send of instruments controlled in real time (see bp_revsend)
gaRevSendR  init    0

; -- CREATE THE EFFECT (held for the whole performance) --

schedule "GlobalReverb", 0, -1, 0.7, 16000, 0.3

; -- USER DEFINED OPCODES (as in "0-default.orc") --

; An opcode to convert pitch parameters to cycles per second (cps).
; Parameters less than 15.0 are interpreted as octave.pitchclass format,
; otherwise they are assumed to be frequencies already in cps.
opcode bp_pitch, i, i
ipitchparm    xin

if (ipitchparm < 15.0) then
icps = cpspch(ipitchparm)
else
icps = ipitchparm
endif

xout    icps
endop

; This opcode takes the default BP parameters p3 thru p10 and
; returns two k-rate signals for the instrument's pitch and volume.
opcode bp_control, kk, iiiiiiii
idur, ip4, ip5, ip6, ip7, ip8, ip9, ip10  xin

ik1    = 1.0 / 127.0        ; scale Midi-range volumes (0-127)
ik2    = log(2.) / 1200.    ; constant to convert cents to frequency ratios
icps  bp_pitch  ip4
ifvol = ip7                ; volume table number
ifcents = ip10            ; pitchbend table number

kvol line ip5, idur, ip6
if (ifvol <= 0) goto volumelin
ilenvol = ftlen(ifvol)
kndxvol line 0, idur, ilenvol
kvol tablei kndxvol, ifvol

volumelin:
kcents line ip8, idur, ip9
if (ifcents <= 0) goto pitchbendlin
ilencents = ftlen(ifcents)
kndxcents line 0, idur, ilencents
kcents tablei kndxcents, ifcents

pitchbendlin:
kpitch = icps * exp(kcents * ik2)

xout    kpitch, kvol * ik1
endop

; A parameter given as beginning & end values, or as a table if its number is positive
opcode bp_param, k, iiii
idur, istart, iend, itable  xin
kval line istart, idur, iend
if (itable > 0) then
ilen = ftlen(itable)
kndx line 0, idur, ilen
kval tablei kndx, itable
endif
xout    kval
endop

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

; Stereo position (0 = left, 1 = right) from the panoramic parameters (range 0-127):
; beginning & end values, or a table if its number is positive
opcode bp_pan, k, iiii
idur, ipan1, ipan2, ipantab  xin
kpan   bp_param  idur, ipan1 / 127, ipan2 / 127, ipantab
if (ipantab > 0) then
kpan   = kpan / 127
endif
kpan   limit  kpan, 0, 1
xout    kpan
endop

; Pan and reverb send of an instrument (p1) set in real time by BP3: an interaction file ("-in") containing
; "IN Pan instrument N = controller #C channel M" or "IN Reverb instrument N = controller #C channel M" makes BP3
; set the control channel "bp_pan_N" (-1 to 1, 0 = unchanged) or "bp_reverb_N" (multiplier, 1 = unchanged)
; whenever the controller moves. A channel that BP3 has not set does not exist, and bp_live gives the default value.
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

; Stereo position (0 = left, 1 = right) moved by "bp_pan_N" (c from -1 to 1):
; towards the left (p * (1 + c)) if c < 0, towards the right (p + (1 - p) * c) otherwise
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

; String of the guitar: two waveguides excited by the impulse response of the body.
; Inputs: pitch (Hz, k-rate), pitch at the start (Hz), normalised velocity (0-1).
; It runs at ksmps = 1, since the delay of a waveguide may not be shorter than one k-period.
opcode bp_guitar, a, kii
kfreq, ifreq, iampn  xin
setksmps 1

; Model parameters: better not touch them!
iatt1    = .996                 ; attenuation
ifco1    = -.058                ; frequency dependent decay
iatt2    = .992                 ; attenuation
ifco2    = -.053                ; frequency dependent decay
ichorus  = 1.002                ; detuning factor ~1
ipluck   = .5 * (1.05 - iampn)  ; pluck point (dependent on note loudness)

kdlt1    = 1 / kfreq
kdlt2    = kdlt1 / ichorus
; delay time in samples (integer) and remaining fraction of a sample
kdltn1   = int(sr * kdlt1)
kdltn2   = int(sr * kdlt2)
kdltf1   = frac(sr * kdlt1)
kdltf2   = frac(sr * kdlt2)

; string excitation = impulse response of the body
knoise   oscil1i  0, 1, ftlen(giGtrBody) / sr, giGtrBody
anoise   upsamp   knoise
; lowpass filter the excitation signal at low amplitude levels
anoise   butterlp  anoise, iampn * iampn * sr / 2
; filtering caused by the plucking point
acomb    delay    anoise, ipluck / ifreq
anoize   = anoise - acomb

; waveguide with loop filter and fractional delay filter,
; 2 parallel structures for the vertical and horizontal polarisations
awgout1  init  0
awgout2  init  0
imp      = .5
ainput1  = anoize * imp
ainput2  = anoize * (1 - imp)

atemp1   delayr  1/20
awg1     deltapn  kdltn1
alpf1    filter2  awg1, 1, 1, 1 + ifco1, ifco1
afdf1    biquad   alpf1, 1 - kdltf1, kdltf1, 0, 1, 0, 0
awgout1  = iatt1 * afdf1
         delayw  ainput1 + awgout1

igc      = .01
atemp2   delayr  1/20
awg2     deltapn  kdltn2
alpf2    filter2  awg2, 1, 1, 1 + ifco2, ifco2
afdf2    biquad   alpf2, 1 - kdltf2, kdltf2, 0, 1, 0, 0
awgout2  = .97 * iatt2 * alpf2
         delayw  ainput2 + igc * awgout1 + awgout2

imo      = .5
aout     = imo * awgout1 + (1 - imo) * awgout2
xout     aout
endop

; Reverb send of an instrument set by "bp_reverb_N" (multiplier, 1 = unchanged): the instrument sends its
; output aL, aR as before, and this opcode adds (multiplier - 1) times it to the input of the reverb only
; (bus gaRevSendL, gaRevSendR read by GlobalReverb), so that 0 makes it dry and 4 gives 4 times more reverb
opcode bp_revsend, 0, aai
aL, aR, iinstr  xin
kverb   bp_live  "reverb", iinstr, 1
gaRevSendL = gaRevSendL + aL * (kverb - 1)
gaRevSendR = gaRevSendR + aR * (kverb - 1)
endop

; -- INSTRUMENT --

; Acoustic guitar, commuted waveguide synthesis
instr 1
idur     = p3
if (idur < 0.01) then           ; BP3 may write notes of duration 0
turnoff
endif
ipc      = pcount()
kpitch, kvol  bp_control  idur, p4, p5, p6, p7, p8, p9, p10
kmix     bp_gain  p1                  ; volume controlled in real time (see bp_gain)
ifreq    bp_pitch  p4
; maximum output amplitude: 6000 in "guitar.orc" (0dbfs = 32768), raised by 3 dB because GlobalReverb
; passes 70 % of the dry sound, so that the level is that of "guitar.orc" (several strings sound together)
iamp     = 8500 / 32768

ivel     = (ipc >= 11 ? p(11) : 0)                      ; attack velocity,
ivel     = (ivel > 0 ? ivel : p5)                       ; or the beginning volume if not supplied
ivel     limit  ivel, 1, 127
iampn    = ivel / 127           ; normalised amplitude
if (ipc >= 11 && p(11) > 0) then
kvolgain = kvol * 127 / 64
else
kvolgain = kvol * 127 / ivel    ; the beginning volume is the velocity: only its changes matter
endif

kmp      linsegr  1, 1, 1, .25, 0   ; the string is damped within 0.25 s after the end of the note
aout     bp_guitar  kpitch, ifreq, iampn
aout     = iamp * iampn * kvolgain * kmp * kmix * aout

; stereo position (the centre if not supplied): at the centre both channels get the whole sound
ipan1    = (ipc >= 17 ? p(15) : 64)
ipan2    = (ipc >= 17 ? p(16) : 64)
ipant    = (ipc >= 17 ? p(17) : 0)
kpan     bp_pan  idur, ipan1, ipan2, ipant
kpan     bp_livepan  kpan, p1              ; pan controlled in real time
kgl      limit  sqrt(2) * cos(kpan * $M_PI_2), 0, 1
kgr      limit  sqrt(2) * sin(kpan * $M_PI_2), 0, 1
gaReverbL = gaReverbL + aout * kgl
gaReverbR = gaReverbR + aout * kgr
bp_revsend  aout * kgl, aout * kgr, p1     ; reverb send controlled in real time
endin

; -- EFFECT INSTRUMENT --

; Global reverb effect
;    p4    feedback level (range 0-1)
;     p5    filter cutoff frequency
;     p6    wet/dry mix (range 0-1)
instr GlobalReverb
ifeedbk = p4
icutoff = p5
iwet = p6
idry = 1.0 - iwet

ainl    =        gaReverbL
ainr    =        gaReverbR
asendl  =        gaRevSendL      ; reverb sends of instruments controlled in real time (see bp_revsend)
asendr  =        gaRevSendR
gaReverbL =      0
gaReverbR =      0
gaRevSendL =     0
gaRevSendR =     0

arevl, arevr  reverbsc  ainl + asendl, ainr + asendr, ifeedbk, icutoff

aoutl    dcblock2    idry*ainl + iwet*arevl
aoutr    dcblock2    idry*ainr + iwet*arevr

; Peak limiter: signals below -6 dBFS (amplitude 0.5) pass unchanged, louder
; peaks are squeezed under 0 dBFS instead of clipping. Both channels share one
; detector so the stereo image does not move during peaks.
; The 50 ms look-ahead delays the whole output by 50 ms.
adetect  max        abs(aoutl), abs(aoutr)
aoutl    compress2  aoutl, adetect, -90, -6, -3, 1000, 0.0002, 0.2, 0.05
aoutr    compress2  aoutr, adetect, -90, -6, -3, 1000, 0.0002, 0.2, 0.05
aoutl    limit      aoutl, -0.99, 0.99    ; safety net for any residual overshoot
aoutr    limit      aoutr, -0.99, 0.99

outs        aoutl, aoutr
endin
