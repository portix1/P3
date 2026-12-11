#!/usr/bin/env python3
"""Empreintes des guides intégrés de chaque version publiée de P3.

Produit src/Installation/default-content-history.json : pour chaque adresse
(slug) d'article ou d'actualité du contenu initial, les empreintes SHA-256 des
textes livrés par les versions publiées (étiquettes vX.Y.Z). La migration des
guides ne remplace un guide existant que si son texte est resté identique à
l'une de ces versions. À relancer avant chaque version qui modifie
src/Installation/default-content.json : python3 tools/build_default_content_history.py
"""
import hashlib, json, re, subprocess, sys
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
PATH = 'src/Installation/default-content.json'


def fingerprint(kind, item):
    parts = [item.get('title', '')] + ([item.get('intro', '')] if kind == 'news' else []) + [item.get('body', '')]
    text = '\x00'.join(p.replace('\r\n', '\n').strip(' \n\r\t\v\x00') for p in parts)
    return hashlib.sha256(text.encode('utf-8')).hexdigest()


def main():
    tags = subprocess.run(['git', 'tag', '--list', 'v*'], cwd=ROOT, capture_output=True, text=True, check=True).stdout.split()
    tags = [t for t in tags if re.fullmatch(r'v\d+\.\d+\.\d+', t)]
    tags.sort(key=lambda t: tuple(int(x) for x in t[1:].split('.')))
    history = {'articles': {}, 'news': {}}
    for tag in tags:
        shown = subprocess.run(['git', 'show', f'{tag}:{PATH}'], cwd=ROOT, capture_output=True, text=True)
        if shown.returncode != 0:
            continue
        content = json.loads(shown.stdout)
        for kind in ('articles', 'news'):
            for item in content.get(kind, []):
                slug = item.get('slug', '').strip()
                if slug:
                    known = history[kind].setdefault(slug, [])
                    digest = fingerprint(kind, item)
                    if digest not in known:
                        known.append(digest)
    if not tags:
        sys.exit('Aucune version publiée trouvée (git fetch --tags).')
    history['versions'] = [tags[0], tags[-1]]
    out = ROOT / 'src/Installation/default-content-history.json'
    out.write_text(json.dumps(history, indent=1, ensure_ascii=False) + '\n', encoding='utf-8')
    print(f'{out.relative_to(ROOT)} : {tags[0]} à {tags[-1]}')


if __name__ == '__main__':
    main()
