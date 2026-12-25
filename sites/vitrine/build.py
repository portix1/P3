"""Transforme manuel.md et les captures en contenu prêt à envoyer : content.json et images/*.webp."""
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

def main(captures):
    articles, images = [], {}
    for block in re.split(r'^@@ ', (HERE / 'manuel.md').read_text('utf-8'), flags=re.M)[1:]:
        head, *lines = block.rstrip().split('\n')
        slug, category, cover = (part.strip() for part in head.split('|'))
        title, summary = lines[0][2:], lines[1][2:]
        assert len(summary) <= 170, slug
        articles.append(dict(slug=slug, category=category, title=title, summary=summary, cover=cover, body=render(lines[2:], images)))
    (HERE / 'images').mkdir(exist_ok=True)
    for name in images:
        picture = Image.open(captures / f'{name}.png').convert('RGB')
        if picture.width > 1600:
            picture = picture.resize((1600, round(picture.height * 1600 / picture.width)), Image.LANCZOS)
        picture.save(HERE / 'images' / f'{name}.webp', quality=84, method=6)
    data = dict(images=images, articles=articles)
    (HERE / 'content.json').write_text(json.dumps(data, ensure_ascii=False, indent=1) + '\n', 'utf-8')
    print(len(articles), 'articles', len(images), 'images')

if __name__ == '__main__':
    main(Path(sys.argv[1]))
