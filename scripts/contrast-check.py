#!/usr/bin/env python3
"""WCAG contrast check for the theme tokens in resources/css/app.css (light + dark).

Text pairs need 4.5:1 (normal text); large text / UI components 3:1. Tinted fills
(e.g. 12% primary over a card) are composited before measuring.
  python3 scripts/contrast-check.py
"""
import re, sys, pathlib

css = pathlib.Path(__file__).resolve().parent.parent.joinpath('resources/css/app.css').read_text()

def block(selector):
    m = re.search(re.escape(selector) + r'\s*\{(.*?)\n\}', css, re.S)
    return dict(re.findall(r'--([\w-]+):\s*(#[0-9a-fA-F]{6})\b', m.group(1)))

light = block(':root {\n    --radius')  if False else None
blocks = re.findall(r'(:root|\.dark)\s*\{(.*?)\n\}', css, re.S)
light = dict(re.findall(r'--([\w-]+):\s*(#[0-9a-fA-F]{6})\b', blocks[0][1]))
dark = {**light, **dict(re.findall(r'--([\w-]+):\s*(#[0-9a-fA-F]{6})\b', [b for s, b in blocks if s == '.dark'][0]))}

def rgb(h): h = h.lstrip('#'); return [int(h[i:i + 2], 16) / 255 for i in (0, 2, 4)]
def lum(c): return sum(w * (x / 12.92 if x <= 0.03928 else ((x + 0.055) / 1.055) ** 2.4) for w, x in zip((0.2126, 0.7152, 0.0722), c))
def mix(fg, bg, a): return [a * f + (1 - a) * b for f, b in zip(fg, bg)]
def ratio(a, b):
    la, lb = sorted((lum(a), lum(b)), reverse=True)
    return (la + 0.05) / (lb + 0.05)

PAIRS = [  # (text, background, tint alpha of background over card or None, minimum)
    ('foreground', 'background', None, 4.5), ('foreground', 'card', None, 4.5),
    ('muted-foreground', 'background', None, 4.5), ('muted-foreground', 'card', None, 4.5), ('muted-foreground', 'muted', None, 4.5),
    ('primary-foreground', 'primary', None, 4.5), ('brand-text', 'background', None, 4.5), ('brand-text', 'card', None, 4.5),
    ('brand-text', 'primary', 0.12, 4.5),  # brand badge / active tab text
    ('ai-text', 'background', None, 4.5), ('ai-text', 'card', None, 4.5), ('ai-text', 'ai-from', 0.14, 4.5),  # AI badge
    ('ai-foreground', 'ai-from', None, 4.5), ('ai-foreground', 'ai-to', None, 4.5),
    ('destructive-foreground', 'card', None, 4.5), ('warning', 'card', None, 4.5),
    ('foreground', 'primary', 0.14, 4.5),  # active nav pill label
    ('brand-text-from', 'background', None, 3.0), ('brand-text-to', 'background', None, 3.0),  # gradient headings (large)
    ('ai-text-from', 'background', None, 3.0), ('ai-text-to', 'background', None, 3.0),
    ('panel-admin-text', 'panel-admin', 0.12, 4.5), ('panel-reseller-text', 'panel-reseller', 0.12, 4.5),  # panel pills
    ('ring', 'card', None, 3.0), ('ring', 'background', None, 3.0),  # focus rings
]

failed = 0
for name, t in (('light', light), ('dark', dark)):
    print(f'== {name}')
    for fg, bg, alpha, need in PAIRS:
        if fg not in t or bg not in t:
            print(f'   ?? {fg} on {bg}: token missing'); continue
        back = mix(rgb(t[bg]), rgb(t['card']), alpha) if alpha else rgb(t[bg])
        r = ratio(rgb(t[fg]), back)
        ok = r >= need
        failed += not ok
        print(f"   {'ok ' if ok else 'FAIL'} {r:5.2f}:1 (need {need}) {fg} on {bg}{f' {int(alpha*100)}% tint' if alpha else ''}")
# Email button: white on #058515
r = ratio([1, 1, 1], rgb('#058515')); failed += r < 4.5
print(f"== email button   {'ok ' if r >= 4.5 else 'FAIL'} {r:5.2f}:1 white on #058515")
sys.exit(1 if failed else 0)
