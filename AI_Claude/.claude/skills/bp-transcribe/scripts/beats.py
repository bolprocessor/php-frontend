"""beats.py AUDIO OUT.json: beat dates (seconds) of a recording, with librosa's tracker.
Part of the AI agent package (skill bp-transcribe). Run by bptranscribe.py with the
Python of the audio environment."""
import sys
import json
import numpy as np
import librosa

y, sr = librosa.load(sys.argv[1], sr=22050, mono=True)
onset_env = librosa.onset.onset_strength(y=y, sr=sr)
tempo, frames = librosa.beat.beat_track(onset_envelope=onset_env, sr=sr, units='frames')
times = librosa.frames_to_time(frames, sr=sr)
print('beats: %d, about %.0f per minute' % (len(times), float(np.atleast_1d(tempo)[0])))
json.dump([float(t) for t in times], open(sys.argv[2], 'w'))
