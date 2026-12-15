#!/usr/bin/env python3
"""Copies a php-fpm and the libraries it needs into a folder, so that it runs without Homebrew.

    python3 bundle_php.py /opt/homebrew/opt/php/sbin/php-fpm OUTPUT_FOLDER

OUTPUT_FOLDER/php-fpm and OUTPUT_FOLDER/lib/*.dylib are written; libraries of MacOS (/usr/lib, /System) are not copied.
Called by build-standalone.sh. 2026-12-15 - by Claude
Copyright (c) 2026 by Bernard Bel and contributors. Part of the Bol Processor, BSD licence (License.txt at the root).
"""
import os, re, shutil, subprocess, sys

def run(*command):
    return subprocess.run(command, check=True, capture_output=True, text=True).stdout

def system(name):
    return name.startswith(("/usr/lib/", "/System/"))

def imports(path):
    """Names of the libraries imported (without the name of the library itself)"""
    own = run("otool", "-D", path).strip().splitlines()[1:]
    names = re.findall(r"^\t(\S+) \(compat", run("otool", "-L", path), re.M)
    return [n for n in dict.fromkeys(names) if n not in own]

def rpaths(path):
    return re.findall(r"cmd LC_RPATH\n.*?\n\s+path (\S+) ", run("otool", "-l", path))

def locate(name, origin, main):
    here, top = os.path.dirname(origin), os.path.dirname(main)
    expand = lambda p: p.replace("@loader_path", here).replace("@executable_path", top)
    if name.startswith("@rpath/"):
        candidates = [os.path.join(expand(r), name[7:]) for r in rpaths(origin) + rpaths(main)] + [os.path.join(here, name[7:])]
    else:
        candidates = [expand(name)]
    for c in candidates:
        if os.path.isfile(c): return os.path.realpath(c)
    sys.exit("Library not found: %s (needed by %s)" % (name, origin))

main, out = os.path.realpath(sys.argv[1]), sys.argv[2]
lib = os.path.join(out, "lib")
os.makedirs(lib, exist_ok=True)
copied = {}                                  # file name -> original
todo = [(main, os.path.join(out, "php-fpm"), "@executable_path/lib/")]
shutil.copy(main, todo[0][1])
while todo:
    original, copy, prefix = todo.pop()
    os.chmod(copy, 0o755)
    changes = []
    for name in imports(original):
        if system(name): continue
        source = locate(name, original, main)
        base = os.path.basename(name)
        if base in copied and copied[base] != source:
            sys.exit("Two libraries are called %s: %s and %s" % (base, copied[base], source))
        if base not in copied:
            copied[base] = source
            target = os.path.join(lib, base)
            shutil.copy(source, target)
            todo.append((source, target, "@loader_path/"))
        changes += ["-change", name, prefix + base]
    if copy.endswith(".dylib"): changes += ["-id", "@loader_path/" + os.path.basename(copy)]
    for r in rpaths(original): changes += ["-delete_rpath", r]
    if changes: subprocess.run(["install_name_tool"] + changes + [copy], check=True, stderr=subprocess.DEVNULL)
    subprocess.run(["codesign", "--force", "--sign", "-", copy], check=True, stderr=subprocess.DEVNULL)

# No reference to a library outside the folder may be left
for f in [os.path.join(out, "php-fpm")] + [os.path.join(lib, b) for b in copied]:
    left = [n for n in imports(f) if not system(n) and not n.startswith(("@executable_path/lib/", "@loader_path/"))]
    if left: sys.exit("%s still needs %s" % (f, ", ".join(left)))
print("%d libraries" % len(copied))
