#!/usr/bin/env python3
"""Fabrication du catalogue : archives reproductibles, numéro croissant, signature vérifiée par le moteur."""
import contextlib
import io
from pathlib import Path
import subprocess
import tempfile

import build_catalogue
from build_module import ROOT, build as build_module
from build_theme import build as build_theme

WANTED = ['module:share', 'module:dwl', 'theme:univers-guitare', 'theme:six-cordes', 'theme:six-cordes-lecture',
          'theme:six-cordes-ux-clair', 'theme:six-cordes-ux-clair-v018']


def quiet(action, *arguments):
    with contextlib.redirect_stdout(io.StringIO()):
        return action(*arguments)


def refused(action, text):
    try:
        quiet(action)
    except ValueError as error:
        assert text in str(error), str(error)
        return
    raise AssertionError('Refus attendu : ' + text)


for action, name in [(build_module, 'share'), (build_theme, 'univers-guitare')]:
    first = quiet(action, name).read_bytes()
    assert quiet(action, name).read_bytes() == first, 'Archive non reproductible : ' + name

with tempfile.TemporaryDirectory() as temporary:
    work = Path(temporary)
    folder = work / 'catalogue'
    key, public, signature = work / 'key.pem', work / 'public.pem', work / 'catalogue.sig'
    subprocess.run(['openssl', 'genpkey', '-algorithm', 'RSA', '-pkeyopt', 'rsa_keygen_bits:3072', '-out', str(key)],
                   check=True, capture_output=True)
    subprocess.run(['openssl', 'pkey', '-in', str(key), '-pubout', '-out', str(public)], check=True, capture_output=True)

    def publish(wanted):
        quiet(build_catalogue.compose, folder, wanted, {}, '2026-01-01', '0' * 40)
        subprocess.run(['openssl', 'dgst', '-sha256', '-sign', str(key), '-out', str(signature), str(folder / 'to-sign.txt')],
                       check=True)
        quiet(build_catalogue.seal, folder, signature)

    def check():
        return subprocess.run(['php', str(ROOT / 'tools/check_catalogue.php'), str(folder), str(public)],
                              capture_output=True, text=True)

    publish(WANTED)
    result = check()
    assert result.returncode == 0, result.stderr
    refused(lambda: build_catalogue.compose(folder, WANTED, {}, '2026-01-01', '0' * 40), 'Nothing new')
    publish(['module:insights'])
    assert build_catalogue.published(folder)['serial'] == 2
    assert check().returncode == 0

    listed = build_catalogue.published(folder)['packages']
    archive = folder / 'archives' / listed[0]['file']
    original = archive.read_bytes()
    archive.write_bytes(original + b'x')
    assert check().returncode != 0, 'Archive modifiée acceptée'
    archive.write_bytes(original)
    envelope = folder / 'catalogue.json'
    envelope.write_bytes(envelope.read_bytes().replace(b'2026-01-01', b'2026-01-02', 1))
    assert check().returncode != 0, 'Liste modifiée acceptée'

print('Catalogue : archives reproductibles, numéro croissant et signature vérifiée par le moteur : OK')
