#!/usr/bin/env python3
"""Vérifie le catalogue officiel : empreinte, archives présentes et conformes, Articles absent (livré avec le moteur)."""
import hashlib
import json

from build_module import ROOT, build

catalogue_bytes = (ROOT / 'distribution/catalogue.json').read_bytes()
expected_checksum = hashlib.sha256(catalogue_bytes).hexdigest() + '  catalogue.json\n'
assert (ROOT / 'distribution/catalogue.sha256').read_text() == expected_checksum, 'Empreinte du catalogue périmée'
catalogue = json.loads(catalogue_bytes)
assert catalogue['schema'] == 1

# Articles fait partie du moteur : il ne se distribue plus comme extension autonome.
assert not [p for p in catalogue['packages'] if p.get('id') == 'articles'], 'Articles ne doit plus figurer au catalogue'
assert not list((ROOT / 'distribution').glob('P3-articles-*.zip')), 'Archive autonome d\'Articles résiduelle'

listed = set()
for package in catalogue['packages']:
    archive = ROOT / 'distribution' / package['file']
    assert archive.is_file(), 'Archive manquante : ' + package['file']
    assert hashlib.sha256(archive.read_bytes()).hexdigest() == package['sha256'], 'Empreinte différente : ' + package['file']
    listed.add(package['file'])
extra = {p.name for p in (ROOT / 'distribution').glob('P3-*.zip')} - listed
assert not extra, 'Archives non déclarées au catalogue : ' + ', '.join(sorted(extra))

# Le constructeur de modules reste reproductible (utilisé pour les modules publiés à part).
produced = build('articles')
first = produced.read_bytes()
build('articles')
assert produced.read_bytes() == first, 'Le constructeur de modules n\'est pas reproductible'
print('Catalogue : empreinte, archives déclarées et Articles livré avec le moteur : OK')
