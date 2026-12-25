"""Transforme manuel.md en contenu prêt à envoyer.

python3 sites/vitrine/build.py <dossier de captures PNG> : content.json et images/*.webp, pour le site vitrine.
python3 sites/vitrine/build.py --moteur : les pages pour développeurs livrées avec P3, dans
src/Installation/default-content.json (sans images ; lancer ensuite les tests et prévoir une migration).
"""
import html, json, re, sys
from pathlib import Path
from PIL import Image

HERE = Path(__file__).parent

def inline(text):
    text = html.escape(text, quote=False)
    codes = []
    text = re.sub(r'`([^`]+)`', lambda found: codes.append(found[1]) or f'\0{len(codes) - 1}\0', text)
    text = re.sub(r'\*\*(.+?)\*\*', r'<strong>\1</strong>', text)
    text = re.sub(r'\[([^\]]+)\]\(([^)]+)\)', r'<a href="\2">\1</a>', text)
    return re.sub(r'\0(\d+)\0', lambda found: f'<code>{codes[int(found[1])]}</code>', text)

def table(rows):
    cells = [[inline(cell.strip()) for cell in row.strip('| ').split(' | ')] for row in rows]
    head = ''.join(f'<th scope="col">{cell}</th>' for cell in cells[0])
    body = ''.join('<tr>' + ''.join(f'<td>{cell}</td>' for cell in row) + '</tr>' for row in cells[1:])
    return f'<table><thead><tr>{head}</tr></thead><tbody>{body}</tbody></table>'

def render(lines, images):
    out, mode, code, rows = [], None, None, []
    def close():
        nonlocal mode
        if mode:
            out.append(f'</{mode}>')
        mode = None
    for line in lines + ['']:
        if code is None and line.startswith('| '):
            close()
            rows.append(line)
            continue
        if rows:
            out.append(table(rows))
            rows = []
        if line == '```':
            close()
            if code is None:
                code = []
            else:
                out.append('<pre><code>' + html.escape('\n'.join(code)) + '</code></pre>')
                code = None
            continue
        if code is not None:
            code.append(line)
            continue
        item = re.match(r'(?:(-)|\d+\.) (.+)', line)
        if item:
            kind = 'ul' if item[1] else 'ol'
            if mode != kind:
                close()
                out.append(f'<{kind}>')
                mode = kind
            out.append(f'<li>{inline(item[2])}</li>')
            continue
        close()
        if not line.strip():
            continue
        if line.startswith('## '):
            out.append(f'<h2>{inline(line[3:])}</h2>')
        elif line.startswith('### '):
            out.append(f'<h3>{inline(line[4:])}</h3>')
        elif line.startswith('!code '):
            source = (HERE / 'exemples' / line[6:]).read_text('utf-8').rstrip()
            out.append('<pre><code>' + html.escape(source) + '</code></pre>')
        elif line.startswith('!img '):
            name, alt = (part.strip() for part in line[5:].split('|', 1))
            images[name] = alt
            out.append(f'<figure class="portix-image-figure"><img src="@@{name}@@" alt="{html.escape(alt)}" /></figure>')
        elif re.match(r'!(advice|warning|note) ', line):
            kind, text = line[1:].split(' ', 1)
            out.append(f'<div class="portix-callout portix-callout-{kind}"><p>{inline(text)}</p></div>')
        else:
            out.append(f'<p>{inline(line)}</p>')
    close()
    return '\n'.join(out)

def read():
    articles, images = [], {}
    for block in re.split(r'^@@ ', (HERE / 'manuel.md').read_text('utf-8'), flags=re.M)[1:]:
        head, *lines = block.rstrip().split('\n')
        slug, category, cover = (part.strip() for part in head.split('|'))
        title, summary = lines[0][2:], lines[1][2:]
        assert len(summary) <= 170, slug
        articles.append(dict(slug=slug, category='' if category == '-' else category, title=title, summary=summary, cover=cover, body=render(lines[2:], images)))
    return articles, images

def main(captures):
    articles, images = read()
    (HERE / 'images').mkdir(exist_ok=True)
    for name in images:
        picture = Image.open(captures / f'{name}.png').convert('RGB')
        if picture.width > 1600:
            picture = picture.resize((1600, round(picture.height * 1600 / picture.width)), Image.LANCZOS)
        picture.save(HERE / 'images' / f'{name}.webp', quality=84, method=6)
    data = dict(images=images, articles=articles)
    (HERE / 'content.json').write_text(json.dumps(data, ensure_ascii=False, indent=1) + '\n', 'utf-8')
    print(len(articles), 'articles', len(images), 'images')

def engine():
    path = HERE.parent.parent / 'src/Installation/default-content.json'
    raw = path.read_text('utf-8')
    data = json.loads(raw)
    delivered = {item['slug'] for item in data['articles']}
    category = 'guide-du-developpeur'
    guides = [item for item in read()[0] if item['category'] == 'Guide du développeur']
    known = delivered | {item['slug'] for item in guides}
    # Le site vitrine a une page par sujet ; P3 livre un seul guide d'administration.
    elsewhere = {'changer-de-theme': 'administration-de-portix-3'}
    result = []
    for position, item in enumerate(guides):
        body = re.sub(r'<figure class="portix-image-figure">.*?</figure>\n?', '', item['body'])
        for old, new in elsewhere.items():
            body = body.replace(f'href="{old}.html"', f'href="{new}.html"')
        missing = [slug for slug in re.findall(r'href="([a-z0-9-]+)\.html"', body) if slug not in known]
        assert '@@' not in body and not missing, (item['slug'], missing)
        result.append(dict(category_slug=category, title=item['title'], slug=item['slug'], body=body, position=position))
    first = next(index for index, item in enumerate(data['articles']) if item['category_slug'] == category)
    others = [item for item in data['articles'] if item['category_slug'] != category]
    data['articles'] = others[:first] + result + others[first:]
    path.write_text(json.dumps(data, ensure_ascii=False, indent=2) + ('\n' if raw.endswith('\n') else ''), 'utf-8')
    print(len(result), 'pages pour développeurs dans', path.name)

if __name__ == '__main__':
    engine() if sys.argv[1] == '--moteur' else main(Path(sys.argv[1]))
