#!/usr/bin/env python3
"""Builds languages/autoblog.pot, languages/autoblog-pt_BR.po and .mo.

Usage: python3 tools/i18n.py
Strings are extracted from the PHP sources; the Portuguese translations live in
tools/pt_BR.json (msgid -> msgstr). Missing translations are reported.
"""
import json
import os
import re
import struct
import sys

ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
FUNCS = r"(?:__|_e|esc_html__|esc_html_e|esc_attr__|esc_attr_e)"
SINGLE = re.compile(FUNCS + r"""\(\s*'((?:[^'\\]|\\.)*)'\s*,\s*'autoblog'""")
DOUBLE = re.compile(FUNCS + r"""\(\s*"([^"]*)"\s*,\s*'autoblog'""")
PLURAL = re.compile(r"""\b_n\(\s*'((?:[^'\\]|\\.)*)'\s*,\s*'((?:[^'\\]|\\.)*)'\s*,[^,]+,\s*'autoblog'""")


def extract():
    singles, plurals = [], []
    for base, dirs, files in os.walk(ROOT):
        dirs[:] = [d for d in dirs if d not in ('.git', 'node_modules', 'tools')]
        for name in sorted(files):
            if not name.endswith('.php'):
                continue
            text = open(os.path.join(base, name), encoding='utf-8').read()
            for m in list(SINGLE.finditer(text)) + list(DOUBLE.finditer(text)):
                value = m.group(1).replace("\\'", "'")
                if value not in singles:
                    singles.append(value)
            for m in PLURAL.finditer(text):
                pair = (m.group(1).replace("\\'", "'"), m.group(2).replace("\\'", "'"))
                if pair not in plurals:
                    plurals.append(pair)
    return singles, plurals


def po_escape(s):
    return s.replace('\\', '\\\\').replace('"', '\\"').replace('\n', '\\n')


def write_mo(path, entries):
    """entries: dict of msgid(bytes) -> msgstr(bytes); msgid may contain \\0 for plurals."""
    keys = sorted(entries)
    ids = b''
    strs = b''
    offsets = []
    for k in keys:
        offsets.append((len(ids), len(k), len(strs), len(entries[k])))
        ids += k + b'\0'
        strs += entries[k] + b'\0'
    n = len(keys)
    keystart = 7 * 4 + 16 * n
    valuestart = keystart + len(ids)
    koffsets, voffsets = [], []
    for o1, l1, o2, l2 in offsets:
        koffsets += [l1, o1 + keystart]
        voffsets += [l2, o2 + valuestart]
    out = struct.pack('Iiiiiii', 0x950412de, 0, n, 7 * 4, 7 * 4 + n * 8, 0, 0)
    out += struct.pack('%di' % len(koffsets), *koffsets)
    out += struct.pack('%di' % len(voffsets), *voffsets)
    out += ids + strs
    open(path, 'wb').write(out)


def main():
    singles, plurals = extract()
    tr = json.load(open(os.path.join(ROOT, 'tools', 'pt_BR.json'), encoding='utf-8'))
    header = (
        'Project-Id-Version: AutoBlog\n'
        'MIME-Version: 1.0\n'
        'Content-Type: text/plain; charset=UTF-8\n'
        'Content-Transfer-Encoding: 8bit\n'
    )
    lang_dir = os.path.join(ROOT, 'languages')
    os.makedirs(lang_dir, exist_ok=True)

    pot = ['msgid ""', 'msgstr ""', '"%s"' % po_escape(header), '']
    po = ['msgid ""', 'msgstr ""', '"%s"' % po_escape(header + 'Language: pt_BR\nPlural-Forms: nplurals=2; plural=(n > 1);\n'), '']
    mo = {b'': (header + 'Language: pt_BR\nPlural-Forms: nplurals=2; plural=(n > 1);\n').encode()}
    missing = []

    for s in singles:
        t = tr.get(s, '')
        if not t:
            missing.append(s)
        pot += ['msgid "%s"' % po_escape(s), 'msgstr ""', '']
        po += ['msgid "%s"' % po_escape(s), 'msgstr "%s"' % po_escape(t), '']
        if t:
            mo[s.encode()] = t.encode()

    for one, many in plurals:
        t = tr.get(one + '|' + many, ['', ''])
        if not t[0]:
            missing.append(one)
        pot += ['msgid "%s"' % po_escape(one), 'msgid_plural "%s"' % po_escape(many), 'msgstr[0] ""', 'msgstr[1] ""', '']
        po += ['msgid "%s"' % po_escape(one), 'msgid_plural "%s"' % po_escape(many),
               'msgstr[0] "%s"' % po_escape(t[0]), 'msgstr[1] "%s"' % po_escape(t[1]), '']
        if t[0]:
            mo[(one + '\0' + many).encode()] = (t[0] + '\0' + t[1]).encode()

    open(os.path.join(lang_dir, 'autoblog.pot'), 'w', encoding='utf-8').write('\n'.join(pot))
    open(os.path.join(lang_dir, 'autoblog-pt_BR.po'), 'w', encoding='utf-8').write('\n'.join(po))
    write_mo(os.path.join(lang_dir, 'autoblog-pt_BR.mo'), mo)

    print('%d strings, %d plurals, %d missing' % (len(singles), len(plurals), len(missing)))
    for m in missing:
        print('  missing:', m)
    return 1 if missing else 0


if __name__ == '__main__':
    sys.exit(main())
