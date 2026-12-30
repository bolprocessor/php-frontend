Bol Processor: real-time OSC
============================

With the output format "Real-time OSC", the Bol Processor sends each note as an OSC message
(Open Sound Control) over UDP to a program such as Max, Pd, Max for Live, TouchDesigner...
which plays it. Messages are sent at the date of each event (not in advance), so the receiving
program acts on them as they arrive.

The destination (host and port, 127.0.0.1 and 7400 by default) is set on the project page,
below the output format. The console option is: --osc port[@host]

Messages
--------
/bp/start
    A performance begins.

/bp/note  id instrument name key freq duration velocity channel  [name value]...
    A note begins.
    id          (int)    number of the note, also sent by /bp/off
    instrument  (int)    instrument number (_ins())
    name        (string) instrument name in the '-sc' or '-cs' file of the project, or "bp<n>"
    key         (int)    MIDI key (0-127)
    freq        (float)  pitch in Hz, including the tuning of scales (_scale())
    duration    (float)  seconds; 0 for out-time notes such as <<C4>>, used as signals
    velocity    (float)  MIDI velocity (0-127); for the lines of a sound-object's Csound score, the velocity of the object (_vel())
    channel     (int)    MIDI channel (1-16)
    then pairs of a name and a value (float), depending on the instrument:
        vol, vol2       beginning and end volume (_volume(), 0-127)
        vel             attack velocity field (_vel())
        pan, pan2       beginning and end panoramic (_pan(), 0-127, 64 = centre)
        mod, mod2       beginning and end modulation (_mod(), 0-16383)
        press, press2   beginning and end pressure
        bend, bend2     beginning and end pitchbend (cents)
        NAME, NAME2     additional parameters of the instrument (e.g. _value(splash,250))

/bp/off  id instrument name key channel
    The note 'id' ends (not sent for notes of duration 0).

/bp/env  id instrument name parameter  time value  time value...
    Sent after the /bp/note of note 'id', at the same date, for each parameter following a curve during the note
    (e.g. values given by _value() or _volume() inside a prolonged note): its values at times in seconds from the start
    of the note, from 0 to the duration of the note. 'parameter' is the name used in /bp/note (vol, bend, press, mod, pan,
    or the name of an additional parameter). A parameter going straight from its start value to its end value gets no /bp/env.

/bp/gain  instrument name value
/bp/pan  instrument name value
/bp/reverb  instrument name value
    Sent when an interaction file (-in) assigns a MIDI controller to the volume, pan or reverb of an instrument:
    for every controlled instrument at the start of the performance, then each time the controller moves (at most
    every 20 ms). They act on the notes sounding as well as on the following ones. 'value' (float):
    gain: multiplier of the level, 1 = unchanged (controller at 90), about 4 = +12 dB (127), 0 = silence
          (an interaction file may give the controller another range in dB);
    pan: -1 = fully left (controller at 0), 0 = unchanged (64), 1 = fully right (127);
    reverb: multiplier of the part of the sound sent to the reverb, 1 = unchanged (64), about 4 (127), 0 = dry.

/bp/stop
    The performance is stopped or paused, or PANIC: silence all notes. It may be sent twice.
    After a pause, the notes silenced don't start again, but their /bp/off is still sent.

/bp/end
    The performance is over. Not sent after STOP or PANIC, which end with /bp/stop.

Examples
--------
BP_OSC_receiver.maxpat (Max) and BP_OSC_receiver.pd (Pd) print the messages and play each
note with a sine wave, one note at a time. For polyphony, send /bp/note to the voices of a
[poly~] (Max) or [clone] (Pd), using 'id' to find the voice of a /bp/off.

In Max: [udpreceive 7400] -> [route /bp/note /bp/off /bp/stop ...]
In Pd:  [netreceive -u -b 7400] -> [oscparse] -> [list trim] -> [route bp] -> [route note off stop ...]

Robot dancers and horse
-----------------------
dancer.py and dancer-with-flags.py are small Python 3 programs (standard library only) that draw a robot in a window.
They listen to the OSC messages of the Bol Processor and move the robot's joints. dancer-with-flags.py is the same robot
holding a semaphore flag in each hand. The Bol Processor itself needs nothing more: it sends OSC whether or not a program listens.
  1. Get a suitable Python (once). The window needs Python's tkinter with Tk 8.6 or later. In "Real-time OSC", the page of
     a project naming a robot shows whether Python was found, with an INSTALL PYTHON button if it wasn't.
     - MacOS: the 'python3' of Apple's Command Line Tools (/usr/bin/python3) has Tk 8.5, whose window hangs, so the program
       refuses it. Install Python from https://www.python.org/downloads/ (the installer includes Tk 8.6).
       Homebrew's Python needs 'brew install python-tk'.
     - Windows: the installer of https://www.python.org includes tkinter.
     - Linux: sudo apt install python3 python3-tk
     Without a suitable Python, run the program with --no-window: it prints the angles instead of drawing the robot.
  2. Open one of the examples of the ctests folder and choose the output "Real-time OSC" (host 127.0.0.1, port 7400).
     Its line "-py.dancer" (or "-py.dancer-with-flags") on top names the robot: the page shows it with a START THE ROBOT button,
     which opens the robot's window. Closing the window stops the robot. The "Change" button chooses another program.
     PRODUCE ITEM(S), or PLAY on a data page, also starts the robot if it is not running.
       -gr.robot_dance:      movements written as notes, with _cont() and _value(); four figures chosen at random (dancer.py).
       -gr.robot_objects:    gestures as time-objects (sound-objects) of -so.robot_objects, named in -al.robot_objects:
                             a clap whose impact falls on the beat at any tempo, a cyclic wave, a nod with limited speed.
                             Each prototype contains a Csound score whose lines are movements of the joints,
                             e.g. "i5 0 0.5 261.626 0 150 0" raises the right arm from 0 to 150 degrees in 0.5 s (dancer.py).
       -da.robot_semaphore:  sentences spelled in the flag semaphore alphabet, e.g. "H E L L O space W O R L D"
                             (dancer-with-flags.py). The letters A to Z and 'space' are time-objects of -so.robot_semaphore,
                             named in -al.robot_semaphore. Each one holds both arms at the angles of the letter, seen by the
                             observer, and the head nods at its end, which shows double letters. The joints' maximum speed
                             makes the arms go from one letter to the next. Type your own sentences on the data page.
       -gr.robot_horse:      a galloping horse (horse.py) whose gaits are time-objects of -so.robot_horse, named in
                             -al.robot_horse: strides of walk, trot, canter and gallop (the gallop within its speed limits),
                             a jump whose takeoff falls on the beat, rearing, neighing, swishing the tail.
  3. Click PRODUCE ITEM(S) for a grammar, or PLAY next to an item of the data project. The robot dances.
On Linux, XAMPP's web server runs as the user 'daemon', which your desktop doesn't allow to open windows. Allow it once
by typing in a terminal (without sudo):
       mkdir -p ~/.config/autostart && printf '[Desktop Entry]\nType=Application\nName=Bol Processor robots\nExec=xhost +SI:localuser:daemon\n' > ~/.config/autostart/bolprocessor-xhost.desktop
then log out and in again (or type 'xhost +SI:localuser:daemon' to allow it right away).
If the robot doesn't start from the interface, start it in a terminal (Command Prompt or PowerShell on Windows),
from its folder, and leave it running. The paths are those of a standard installation:
       MacOS with MAMP:    cd /Applications/MAMP/htdocs/bolprocessor/osc_resources
                           /usr/local/bin/python3 dancer.py
       MacOS with XAMPP:   cd /Applications/XAMPP/xamppfiles/htdocs/bolprocessor/osc_resources
                           /usr/local/bin/python3 dancer.py
       Windows with MAMP:  cd C:\MAMP\htdocs\bolprocessor\osc_resources
                           py dancer.py
       Windows with XAMPP: cd C:\xampp\htdocs\bolprocessor\osc_resources
                           py dancer.py
       Linux with XAMPP:   cd /opt/lampp/htdocs/bolprocessor/osc_resources
                           python3 dancer.py
       BolProcessor.app:   cd /Applications/BolProcessor.app/Contents/Resources/www/osc_resources
                           /usr/local/bin/python3 dancer.py
                           (if the application is elsewhere, replace /Applications with its folder)
     (dancer-with-flags.py and horse.py in the same way; add --help for the options). It waits for messages on port 7400.
The robots, these examples of receivers and your own programs are listed in the OSC resource folder of the interface
(link "OSC resource folder" on project pages in "Real-time OSC"). Duplicate copies a file to osc_resources_private,
where it can be changed, e.g. to drive real servos in send_to_hardware().
Each joint is an instrument of -cs.Robot (torso, head, leftarm, leftforearm, rightarm, rightforearm), whose angle in degrees
is the parameter named like it: a note of 'leftarm' moves the left arm from the value of _value(leftarm,...) at its beginning
to its value at its end, following /bp/env if any.
The joints of horse.py are the instruments of -cs.Horse: body (pitch, positive when rearing), neck, head, tail,
foreleft, foreright, hindleft, hindright (upper part of the legs: 0 vertical, positive forward), foreleftknee,
forerightknee, hindlefthock, hindrighthock (flexion in degrees), lift (height of the lowest hoof above the ground, in pixels)
and pace (speed of the ground in pixels per second). The horse keeps its lowest hoof on the ground unless 'lift' raises it.
See https://bolprocessor.org/robot-horse/ (also: riding it with the pads and faders of a MIDI controller, -gr.robot_horse_pads)
See also https://bolprocessor.org/robot-puppet/ for the dancers,
and https://bolprocessor.org/usage-in-robotics/

Ableton Live
------------
Live plays MIDI, so the simplest connection is real-time MIDI (no OSC):
  1. On MacOS, open Audio MIDI Setup > Window > Show MIDI Studio > IAC Driver, check "Device is online"
     and use a bus that no other program listens to (e.g. "Bus 2").
  2. In the Bol Processor, choose "Real-time MIDI" and send to this IAC bus (MIDI output of the project page).
  3. In Live, Settings > Link, Tempo & MIDI > MIDI Ports: set "Track" to On for the input of this bus.
  4. Create a MIDI track: MIDI From = the IAC bus, Monitor = In, then load an instrument.
     For several instruments, give each track an input channel (Ch. 1, Ch. 2...) and use _chan() in BP.
  5. Arm the track and record: the production becomes a clip.
  Tunings: Live 12 loads SCALA files (.scl) as tuning systems. Use "Export to SCALA" on a tonality page.
  On Windows, a virtual MIDI cable such as loopMIDI replaces the IAC Driver.

With real-time OSC, Live needs Max for Live (included in Live Suite, or as an add-on of Live Standard).
BP_OSC_to_Live.amxd is a MIDI effect that plays the messages above on the instrument of its track:
  1. Drag BP_OSC_to_Live.amxd from the Finder to a MIDI track, before its instrument.
  2. Choose "Real-time OSC" in the Bol Processor, host 127.0.0.1 and port 7400 (or the port of the device).
  3. Controls of the device:
       Receive OSC   the device listens to the UDP port. With several devices, keep it on in ONE device only:
                     it shares the messages with the others (otherwise notes may be doubled).
       Port          UDP port (7400 by default).
       Channel       plays only the notes of this MIDI channel (_chan()), 0 = all.
       Instrument    plays only the notes of this instrument (_ins()), 0 = all.
  4. For several instruments, put one device on each track and set its Channel or Instrument.
  The device plays the MIDI key and velocity of each note (not 'freq': for microtonal scales, load the
  SCALA export in Live's tuning systems). It sends vol as CC 7, pan as CC 10 and mod as CC 1 (mod/128)
  at the beginning of each note. Notes of duration 0 are played as a note on followed by a note off.
  /bp/stop turns off all keys. MIDI from Live passes through the device.
  To control other parameters, open the device in the Max editor: [zl iter 2] -> [route vol pan mod] gives
  the named values of each note, which can be sent, for example, to [live.remote~] or to Live's API.
  This device has not been tested yet.

OSC input and TouchOSC
----------------------
The Bol Processor also receives OSC messages, in real-time MIDI, Csound, SuperCollider and OSC.
Set the port on the project page, below the MIDI ports: "OSC input", then "Settings" (e.g. 7401).
Check "also from other computers" to receive messages from a phone or tablet. The console option is: --osc-in port[@address]

These messages act as MIDI messages received (interaction file "-in", waits, groups of pads...):
/bp/note key velocity [channel]       a key pressed (velocity 0: released)
/bp/off key [channel]                 a key released
/bp/cc controller value [channel]     a controller (fader, knob...)
/bp/bend value [channel]              pitch bend, 0 to 16383 (8192 = centre)
/bp/pressure value [channel]          channel pressure
/bp/midi status data1 data2           any MIDI message
/bp/start  /bp/continue  /bp/stop     MIDI Start, Continue, Stop
Keys, controllers and values are 0 to 127, channels 1 to 16 (1 if missing). Decimals are rounded.

Other messages:
/bp/K index value                     sets a parameter K, as "Set parameter K9 = 38"
/bp/script "instruction"              executes a script instruction (only from this computer)
/bp/space                             ends _script(Wait for Space)
/bp/quit                              stops the performance, as the STOP button
/bp/ping                              answered with /bp/pong

Sent by the Bol Processor to the programs of the OSC input (at their port, and at the port of OSC input + 1):
/bp/light key state colour            light of a pad of a group "IN Choose ... = pads ..."
                                      (state 0 off, 1 dim, 2 lit, 3 blinking)

BP_TouchOSC_controller.tosc is a layout for TouchOSC (https://hexler.net/touchosc, MacOS, Windows, Linux,
iOS, Android) imitating the AKAI APC mini mk2 of the examples:
    9 faders    /bp/cc 48 to 56, value 0 to 127, channel 1
    24 pads     /bp/note key 0 to 23, velocity 127 when pressed and 0 when released, channel 1
    SPACE       /bp/space
    STOP        /bp/quit
Its faders and pads are named by their numbers.
A project whose glossary is -gl.AKAI_APCmini and which has an interaction file (-in) gets its own layout,
named after it (e.g. robot_horse_pads.tosc for -gr.robot_horse_pads). It is made from its interaction file
when it is downloaded:
    - the faders and pads are those of the interaction file, with their controllers, keys and channels;
    - their names are taken from its comments, e.g. "// gait: stand, walk, trot..." after a group of pads
      (one name per pad, separated by commas), or "// hoofbeats: ..." after a volume, pan or reverb;
    - the pads have the colours of their groups.
A change of the interaction file gives a new layout, to be downloaded again.
TouchOSC is not part of the Bol Processor: it is a commercial app by Hexler. Install it on a phone or tablet
(App Store, Google Play) or on a computer (download from https://hexler.net/touchosc).
To use it:
1. On a project page in a real-time format (MIDI, Csound, SuperCollider, OSC), click "Settings" on the line
   "OSC input", below the MIDI ports, type a port (e.g. 7401) and click SAVE
   (check "also from other computers" for a phone or tablet).
2. Download the layout with the link "TouchOSC layout", shown below the line "OSC input" once it is on,
   and open it in TouchOSC. This is the layout of the project if it has one, otherwise BP_TouchOSC_controller.tosc.
3. In TouchOSC, open the window "Connections" with the chain icon of the toolbar, tab "OSC":
   - check "Connection 1" and choose "UDP";
   - Host: the IP address of the computer running the Bol Processor (127.0.0.1 if TouchOSC runs on the same computer);
   - Send Port: the same port (7401);
   - Receive Port: leave it empty (type the port of OSC input + 1, 7402, only if the pads don't light up);
   - click "Done".
4. Play the project (e.g. -gr.robot_horse_pads in real-time OSC with the robot horse.py).
In this setup, the MIDI input and output settings of the project are not used: TouchOSC sends OSC messages
to the Bol Processor, which sends OSC messages to the robot (and its sounds to Csound). No MIDI device is needed,
and the MIDI ports may be left as they are.
The pads of the groups of the interaction file ("IN Choose ... = pads ...") are lit as on the APC mini mk2:
    - the option heard is lit;
    - a pad pressed blinks until its option is heard;
    - the other pads of its group are dim.
The Bol Processor sends "/bp/light KEY STATE COLOUR" (STATE 0 off, 1 dim, 2 lit, 3 blinking) to the programs
that sent it OSC input, at the port they send from (where TouchOSC listens when its Receive Port is empty)
and at the port of OSC input + 1. A script of the layout
sends /bp/ping every 2 seconds, so that the Bol Processor knows where to send the lights.
At the end of the performance, the pads get back the colours of the layout.
To change it, edit the layout in TouchOSC's editor, or change the interaction file of the project.
The layouts are made by php/_touchosc.php; "php touchosc_layout.php --generic FILE", run in the folder php,
writes BP_TouchOSC_controller.tosc.

OSC input and Open Stage Control
--------------------------------
BP_OpenStageControl_controller.json is the same layout for Open Stage Control (https://openstagecontrol.ammd.net/),
a free program for MacOS, Windows and Linux. It runs on the computer, and its controls are shown in a window,
or in the browser of a phone or tablet connected to the same network: nothing is installed on the phone.
A project with its own TouchOSC layout also gets its own session, e.g. robot_horse_pads_OpenStageControl.json.
Open Stage Control recognises sessions by their extension ".json"; the Bol Processor lists them in this folder
when their name contains "OpenStageControl".
To use it:
1. Download Open Stage Control from https://openstagecontrol.ammd.net/download/ and install it.
2. On the project page, turn on "OSC input" (e.g. port 7401), as for TouchOSC.
   "also from other computers" is not needed, even for a phone: the messages come from Open Stage Control,
   on the computer.
3. Download the session with the link "Open Stage Control session", below the line "OSC input".
4. Start Open Stage Control. Its launcher fields can only be changed while the server is stopped:
   if a square (stop button) is shown at the top left, click it first. Then:
   - send: 127.0.0.1:7401 (the port of OSC input);
   - load: the session file downloaded;
   - leave "port" (8080) and "osc-port" (empty) as they are;
   - click the start button (triangle);
   - keep these settings with the menu ⋮ > Save, otherwise they are lost when the program quits.
   The controls appear in a window. On a phone or tablet, open in a browser the address shown by the launcher
   (http://IP_ADDRESS_OF_THE_COMPUTER:8080).
5. Play the project.
The pads are lit as with TouchOSC: a script of the session sends /bp/ping every 2 seconds, and Open Stage Control
receives the lights on the port it sends from. Every browser showing the session gets them.
To change the session, use the editor of Open Stage Control, or change the interaction file of the project.
The sessions are made by php/_openstagecontrol.php; "php touchosc_layout.php --generic-ostc FILE", run in the folder
php, writes BP_OpenStageControl_controller.json.

Lights (DMX512) on a simulated stage
------------------------------------
stage.py is a small Python 3 program (standard library only) that shows in a window the lights controlled by the
Bol Processor, without any lamp. It doesn't receive OSC, but the levels of the lamps sent by Art-Net (UDP port 6454)
or sACN (UDP port 5568).
The lamps and their cues are described in a lights file, e.g. "-li.stage", used by "-gr.lights" in the examples.
PRODUCE and PLAY open it when a grammar or data naming a lights file is played in a real-time output format and the lights
are sent to this computer. START THE STAGE, below the MIDI ports, opens it as well. The stage is not a receiver of OSC, so it is not in the menu of Python programs.
It can also be started in a terminal, from the folder "php". Python needs tkinter with Tk 8.6 or later: on MacOS,
the Python of https://www.python.org rather than Apple's:
   /Library/Frameworks/Python.framework/Versions/Current/bin/python3 ../osc_resources/stage.py ../ctests/-li.stage
On Windows and Linux: python3 (or py) ../osc_resources/stage.py ../ctests/-li.stage
Add "--protocol sacn" for sACN, and "--multicast" if it is sent to all receivers (no address in the settings).
To control real lamps, click "Settings" on the line "Lights" of the project, and replace 127.0.0.1 with the address of an
Art-Net or sACN interface, or run a program such as QLC+ receiving these protocols on this computer.
Read https://bolprocessor.org/lights-dmx/
WARNING: DMX must never control anything dangerous (fireworks, machines...), and flashing lights may cause seizures.
