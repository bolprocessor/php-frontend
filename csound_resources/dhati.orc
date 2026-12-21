; Spoken bols of -gr.dhati (syllables cut from phrases of the Piper voice hi_IN-pratham-medium)
; The sound files of bols_pratham/ are distributed under licence CC BY-NC-SA 4.0: see bols_pratham/README.txt
; How to make or change such instruments: https://bolprocessor.org/speech-synthesis/
sr = 44100
ksmps = 16
nchnls = 2
0dbfs = 1

gSdir = "bols_pratham/" ; found in the folder of this orchestra (csound_resources)
giDha  ftgen 0, 0, 0, 1, strcat(gSdir, "dha.wav"), 0, 0, 1
giTi   ftgen 0, 0, 0, 1, strcat(gSdir, "ti.wav"), 0, 0, 1
giGe   ftgen 0, 0, 0, 1, strcat(gSdir, "ge.wav"), 0, 0, 1
giNa   ftgen 0, 0, 0, 1, strcat(gSdir, "na.wav"), 0, 0, 1
giDhee ftgen 0, 0, 0, 1, strcat(gSdir, "dhee.wav"), 0, 0, 1
giRa   ftgen 0, 0, 0, 1, strcat(gSdir, "ra.wav"), 0, 0, 1
giKi   ftgen 0, 0, 0, 1, strcat(gSdir, "ki.wav"), 0, 0, 1
giTa   ftgen 0, 0, 0, 1, strcat(gSdir, "ta.wav"), 0, 0, 1
giKe   ftgen 0, 0, 0, 1, strcat(gSdir, "ke.wav"), 0, 0, 1
giTee  ftgen 0, 0, 0, 1, strcat(gSdir, "tee.wav"), 0, 0, 1
giTirTi ftgen 0, 0, 0, 1, strcat(gSdir, "tir_ti.wav"), 0, 0, 1
giKitT  ftgen 0, 0, 0, 1, strcat(gSdir, "kit_t.wav"), 0, 0, 1
giBols[] fillarray giDha, giTi, giGe, giNa, giDhee, giRa, giKi, giTa, giKe, giTee, giTirTi, giKitT

gaRevL init 0
gaRevR init 0

; Instruments 11 to 20: dha ti ge na dhee ra ki ta ke tee
; p4 = pitch (8.00 = as recorded), p5 -> p6 = volume (90 = as recorded), p8 -> p9 = pitchbend in cents
instr 11, 12, 13, 14, 15, 16, 17, 18, 19, 20, 21, 22
; The syllable is resampled: its playback rate follows the pitch (p4, then pitchbend p8 -> p9 in cents),
; as a voice whose pitch rises gets slightly faster. Nothing is time-stretched, so consonants stay intact.
; A syllable longer than its slot is shortened by a fade at its end.
idur   = p3
ifn    = giBols[p1 - 11]
ilen   = ftlen(ifn) / ftsr(ifn)
itransp = cpspch(p4) / cpspch(8.00)
iratemin = itransp * cent(min(p8, p9))
inat   = ilen / iratemin                  ; natural length at the lowest rate of the line
ifit   = idur * 0.95
iplay  = (inat > ifit ? ifit : inat)
p3     = iplay
kbend  line p8, idur, p9                  ; intonation in cents (prosody of the console)
krate  = itransp * cent(kbend)
kvol   line p5, idur, p6
kamp   = 0.28 * (kvol / 90) ^ 1.5
asig   loscil3 1, krate, ifn, 1, 0
ifade  = (iplay < 0.03 ? iplay / 3 : 0.012)
aenv   linseg 1, iplay - ifade, 1, ifade, 0
asig   = asig * aenv * kamp
outs   asig, asig
gaRevL = gaRevL + asig * 0.15
gaRevR = gaRevR + asig * 0.15
endin

; Instrument 1: lahra (melody played over the qa'ida), soft reed
instr 1
icps   = cpspch(p4) / 2
iamp   = 0.07 * p5 / 64
aenv   linsegr 0, 0.04, 1, p3 - 0.04, 0.8, 0.08, 0
asaw   vco2 iamp, icps
asq    vco2 iamp * 0.5, icps * 1.002, 2, 0.3
asig   moogladder asaw + asq, 1800, 0.1
asig   = asig * aenv
outs   asig * 0.8, asig
gaRevL = gaRevL + asig * 0.2
gaRevR = gaRevR + asig * 0.2
endin

instr 99
aL, aR reverbsc gaRevL, gaRevR, 0.6, 9000
outs   aL, aR
clear  gaRevL, gaRevR
endin
schedule 99, 0, -1
