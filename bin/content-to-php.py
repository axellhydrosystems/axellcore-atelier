#!/usr/bin/env python3
"""
Turns the Portuguese block markup exported from the site (bin/content-i18n/
source/*.html) into the plugin's translatable content files (content/*.php),
the way content/regulation.php is written: the blocks in English, every text
a literal _x() call, the approved Portuguese only in languages/*-pt_BR.po.

  bin/content-to-php.py extract   writes bin/content-i18n/strings.json: every
                                  text of the sources (Portuguese) that has no
                                  English yet in bin/content-i18n/en.json
  bin/content-to-php.py build     writes content/*.php (and the TypeScript template
                                  of the form block) from the sources and
                                  en.json (fails while a text has no English)
  bin/content-to-php.py po        writes the pt_BR entries (msgid English,
                                  msgstr the Portuguese of the source) into
                                  languages/axellcore-atelier-pt_BR.po

  bin/content-to-php.py render    writes bin/content-i18n/source/ back from the
                                  generated files and the .po (the Portuguese
                                  of every text), so the sources need not be in git

The sources (bin/content-i18n/source/) are a working folder that git ignores:
what is committed is the generated content/*.php (and the form template.ts),
en.json and the .po; `render` rebuilds the Portuguese sources from them. Run it
first on a fresh clone, then edit: after editing the landing, the header or the
footer in the site, export the markup into bin/content-i18n/source/ (the
export scripts do), run `extract`, add the English of the new texts to
en.json, run `build`, then the plugin's i18n steps (make-pot, `po`, make-mo,
make-json).

What is translated: the text of text elements (p, h1-h6, li, label, legend,
option, a, button, cite, summary, span...) with its inline markup, the alt,
aria-label, placeholder and title attributes, and in the block comments the
JSON strings alt, ariaLabel, placeholder, label (links, options) and the layer
name (metadata.name).
"""
import json
import os
import re
import sys

ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
I18N = os.path.join(ROOT, 'bin', 'content-i18n')
SOURCE = os.path.join(I18N, 'source')
DOMAIN = 'axellcore-atelier'

# source file => (target, context prefix)
FILES = {
    'atelier-page.html': ('content/atelier-page.php', 'atelier page'),
    'header-part.html': ('content/header-part.php', 'atelier header'),
    'footer-part.html': ('content/footer-part.php', 'atelier footer'),
    'menu.html': ('content/navigation/menu.php', 'atelier menu'),
    'rodape.html': ('content/navigation/rodape.php', 'atelier footer menu'),
    # The landing's hand-written experience cards (until 0.8): Experiences_Migration finds them in a page to replace.
    'legacy-experiences-cards.html': ('content/legacy/experiences-cards-0.8.php', 'atelier page'),
    'form-atelier-template.html': ('src/form/form-atelier/template.ts', 'atelier form'),
}

# Experiences (bin/content-i18n/source/experiences.json): the posts of the
# landing's Query Loop. field => msgctxt; the other fields are not text.
EXPERIENCES = 'experiences.json'
EXPERIENCE_TEXTS = {
    'title': 'experience title',
    'description': 'experience description',
    'city': 'experience city',
    'image_alt': 'experience image alt',
}

INLINE = {'strong', 'em', 'b', 'i', 'mark', 'sup', 'sub', 'small', 'u', 's', 'code', 'abbr', 'br', 'a', 'span', 'cite', 'time'}
ICON = {'img', 'svg'}
SKIP = {'style', 'script', 'svg', 'textarea'}
LETTERS = re.compile(r'[A-Za-zÀ-ÿ]{2}')
TAG = re.compile(r'<(/?)([A-Za-z][\w:-]*)((?:"[^"]*"|\'[^\']*\'|[^>"\'])*?)(/?)>')


def mask(text):
    """Same length, with comments and style/script/svg contents blanked."""
    def blank(m):
        return re.sub(r'[^\n]', ' ', m.group(0))
    text = re.sub(r'<!--.*?-->', blank, text, flags=re.S)
    text = re.sub(r'(<style\b[^>]*>)(.*?)(</style>)', lambda m: m.group(1) + re.sub(r'[^\n]', ' ', m.group(2)) + m.group(3), text, flags=re.S)
    return text


class Node:
    def __init__(self, tag, start, istart):
        self.tag, self.start, self.istart = tag, start, istart
        self.iend = self.end = None
        self.children = []


def parse(masked):
    root = Node('#root', 0, 0)
    stack = [root]
    for m in TAG.finditer(masked):
        closing, tag, attrs, selfclose = m.groups()
        tag = tag.lower()
        if closing:
            node = stack.pop()
            if node.tag != tag:
                raise SystemExit('unbalanced </%s> at %d (open %s)' % (tag, m.start(), node.tag))
            node.iend, node.end = m.start(), m.end()
        elif selfclose or tag in ('br', 'img', 'input', 'hr', 'source', 'meta', 'link'):
            n = Node(tag, m.start(), m.end())
            n.iend, n.end = m.end(), m.end()
            n.void = True
            stack[-1].children.append(n)
        else:
            n = Node(tag, m.start(), m.end())
            n.void = False
            stack[-1].children.append(n)
            stack.append(n)
    if len(stack) != 1:
        raise SystemExit('unclosed <%s>' % stack[-1].tag)
    return root


def strip_tags(s):
    return re.sub(r'<[^>]*>', '', s)


def units(node, text, masked, out, warn):
    """Text units: (start, end) of the inner HTML to translate."""
    for child in node.children:
        if child.void or child.tag in SKIP:
            continue
        kids = [c for c in child.children]
        if all(c.tag in INLINE or c.tag in ICON for c in kids):
            # candidate: descend through pure wrappers
            cand = child
            while True:
                inner_start, inner_end = cand.istart, cand.iend
                real = [c for c in cand.children if c.tag not in ICON]
                if len(real) == 1 and not real[0].void and real[0].tag in INLINE and real[0].tag != 'br':
                    w = real[0]
                    before = masked[inner_start:w.start]
                    after = masked[w.end:inner_end]
                    if not strip_tags(before).strip() and not strip_tags(after).strip():
                        cand = w
                        continue
                break
            s, e = cand.istart, cand.iend
            # trailing/leading icons and whitespace stay outside
            while True:
                m = re.match(r'\s+', masked[s:e])
                if m:
                    s += m.end()
                    continue
                m = re.match(r'<(img|svg)\b[^>]*?/?>(?:.*?</svg>)?', masked[s:e], flags=re.S)
                if m and m.group(1) == 'img':
                    s += m.end()
                    continue
                break
            while True:
                m = re.search(r'\s+$', masked[s:e])
                if m:
                    e = s + m.start()
                    continue
                m = re.search(r'<img\b[^>]*?/?>$', masked[s:e])
                if m:
                    e = s + m.start()
                    continue
                break
            if e > s and LETTERS.search(strip_tags(masked[s:e])):
                out.append((s, e))
            continue
        # block container: descend, and warn about loose text
        pos = child.istart
        for c in kids:
            loose = strip_tags(masked[pos:c.start]).strip()
            if LETTERS.search(loose):
                warn.append('loose text in <%s>: %r' % (child.tag, loose[:60]))
            pos = c.end
        loose = strip_tags(masked[pos:child.iend]).strip()
        if LETTERS.search(loose):
            warn.append('loose text in <%s>: %r' % (child.tag, loose[:60]))
        units(child, text, masked, out, warn)


def attributes(masked, text, out):
    for m in TAG.finditer(masked):
        if m.group(1):
            continue
        attrs = m.group(3)
        base = m.start(3)
        for a in re.finditer(r'\s(alt|aria-label|placeholder|title)="([^"]*)"', attrs):
            if LETTERS.search(a.group(2)):
                out.append((base + a.start(2), base + a.end(2), 'attr'))


def json_strings(text, out):
    """Strings of the block comments: alt, ariaLabel, placeholder, label, layer name."""
    for c in re.finditer(r'<!-- wp:[\w/-]+ (\{.*?\}) /?-->', text):
        body, off = c.group(1), c.start(1)
        for m in re.finditer(r'"(alt|ariaLabel|placeholder|label)":("(?:[^"\\]|\\.)*")', body):
            if LETTERS.search(m.group(2)):
                out.append((off + m.start(2), off + m.end(2), 'json'))
        for m in re.finditer(r'"metadata":\{"name":("(?:[^"\\]|\\.)*")', body):
            out.append((off + m.start(1), off + m.end(1), 'layer'))


def collect(name):
    text = open(os.path.join(SOURCE, name), encoding='utf-8').read()
    masked = mask(text)
    root = parse(masked)
    warn, found = [], []
    tx = []
    units(root, text, masked, tx, warn)
    for s, e in tx:
        found.append((s, e, 'text'))
    attributes(masked, text, found)
    json_strings(text, found)
    found.sort()
    for a, b in zip(found, found[1:]):
        if a[1] > b[0]:
            raise SystemExit('%s: overlapping %r / %r' % (name, text[a[0]:a[1]][:50], text[b[0]:b[1]][:50]))
    return text, found, warn


def value(text, s, e, kind):
    raw = text[s:e]
    return json.loads(raw) if kind in ('json', 'layer') else raw


def context(prefix, kind):
    return '%s %s' % (prefix, {'text': 'text', 'attr': 'attribute', 'json': 'label', 'layer': 'layer name'}[kind])


def php_str(s):
    return "'" + s.replace('\\', '\\\\').replace("'", "\\'") + "'"


def load_en():
    p = os.path.join(I18N, 'en.json')
    return json.load(open(p, encoding='utf-8')) if os.path.exists(p) else {}


def cmd_extract():
    en = load_en()
    todo = {}
    for name in FILES:
        text, found, warn = collect(name)
        for w in warn:
            print('WARN', name, w)
        for s, e, kind in found:
            v = value(text, s, e, kind)
            if v not in en:
                todo[v] = ''
    for _, v in experience_texts():
        if v not in en:
            todo[v] = ''
    json.dump(todo, open(os.path.join(I18N, 'strings.json'), 'w', encoding='utf-8'), ensure_ascii=False, indent=1)
    print(len(todo), 'texts without English (bin/content-i18n/strings.json)')


def experience_texts():
    """(field, Portuguese text) of every translatable field of every experience."""
    path = os.path.join(SOURCE, EXPERIENCES)
    if not os.path.exists(path):
        return []
    rows = json.load(open(path, encoding='utf-8'))
    return [(f, row[f]) for row in rows for f in EXPERIENCE_TEXTS if row.get(f)]


def build_pairs():
    """(context, english, portuguese) of every unit, checking the English is unique."""
    en = load_en()
    pairs = {}
    for name, (_, prefix) in FILES.items():
        text, found, _ = collect(name)
        for s, e, kind in found:
            pt = value(text, s, e, kind)
            if pt not in en or not en[pt]:
                raise SystemExit('no English for %r' % pt)
            key = (context(prefix, kind), en[pt])
            if key in pairs and pairs[key] != pt:
                raise SystemExit('two Portuguese texts have the English %r in %r:\n  %r\n  %r' % (en[pt], key[0], pairs[key], pt))
            pairs[key] = pt
    for field, pt in experience_texts():
        if pt not in en or not en[pt]:
            raise SystemExit('no English for %r' % pt)
        key = (EXPERIENCE_TEXTS[field], en[pt])
        if key in pairs and pairs[key] != pt:
            raise SystemExit('two Portuguese texts have the English %r in %r' % (en[pt], key[0]))
        pairs[key] = pt
    return pairs


def ts_quote(s):
    """A TypeScript string literal as prettier writes it (single quotes unless the text has more of them than double quotes)."""
    q = '"' if s.count("'") > s.count('"') else "'"
    body = s.replace('\\', '\\\\').replace(q, '\\' + q).replace('\n', '\\n')
    return q + body + q


def ts_width(line):
    return len(line.replace('\t', '    '))


def ts_flat(node):
    if isinstance(node, str):
        return node
    return '%s( %s )' % (node[0], ', '.join(ts_flat(a) for a in node[1]))


def ts_call(node, indent, suffix):
    """A call as prettier lays it out: on one line when it fits, else one argument per line."""
    pad = '\t' * indent
    flat = pad + ts_flat(node) + suffix
    if ts_width(flat) <= 80:
        return flat
    lines = [pad + node[0] + '(']
    for i, a in enumerate(node[1]):
        comma = ',' if i < len(node[1]) - 1 else ''
        lines.append('\t' * (indent + 1) + a + comma if isinstance(a, str) else ts_call(a, indent + 1, comma))
    lines.append(pad + ')' + suffix)
    return '\n'.join(lines)


def build_ts(name, prefix, en, text, found):
    ops = []
    pos = 0
    for s, e, kind in found:
        if text[pos:s]:
            ops.append(('lit', text[pos:s]))
        ctx = context(prefix, kind)
        x = ('_x', [ts_quote(en[value(text, s, e, kind)]), ts_quote(ctx), ts_quote(DOMAIN)])
        ops.append(('call', ('attr', [x]) if kind in ('json', 'layer') else x))
        pos = e
    if text[pos:]:
        ops.append(('lit', text[pos:]))
    lines = []
    for i, (kind, v) in enumerate(ops):
        suffix = ' +' if i < len(ops) - 1 else ';'
        lines.append('\t\t\t' + ts_quote(v) + suffix if kind == 'lit' else ts_call(v, 3, suffix))
    return (
        "/**\n * Default content of axell/form-atelier: the inner blocks of the atelier\n"
        " * form, in English with every text translatable (the Portuguese is in\n"
        " * languages/axellcore-atelier-pt_BR.po). Generated by bin/content-to-php.py\n"
        " * from its Portuguese source %s\n * (bin/content-to-php.py render writes it back from this file and the .po);\n * do not edit by hand.\n */\n"
        "import { _x } from '@wordpress/i18n';\n\n"
        "/**\n * A text as a JSON string of a block comment.\n *\n * @param text The (translated) text.\n */\n"
        "const attr = ( text: string ): string => JSON.stringify( text );\n\n"
        "let template: string | undefined;\n\n"
        "/**\n * The template in the editor's language, built when the block is first edited\n"
        " * (the translations are loaded by then).\n *\n * @return The block markup.\n */\n"
        "export function atelierTemplate(): string {\n"
        "\tif ( template === undefined ) {\n\t\ttemplate =\n%s\n\t}\n\treturn template;\n}\n"
    ) % (name, '\n'.join(lines))


def cmd_build():
    en = load_en()
    build_pairs()
    for name, (target, prefix) in FILES.items():
        text, found, _ = collect(name)
        if target.endswith('.ts'):
            path = os.path.join(ROOT, target)
            open(path, 'w', encoding='utf-8').write(build_ts(name, prefix, en, text, found))
            print(target, len(found), 'texts')
            continue
        out, pos = [], 0
        for s, e, kind in found:
            out.append(php_str(text[pos:s]))
            call = "_x( %s, %s, '%s' )" % (php_str(en[value(text, s, e, kind)]), php_str(context(prefix, kind)), DOMAIN)
            out.append('Content_Files::attr( %s )' % call if kind in ('json', 'layer') else call)
            pos = e
        out.append(php_str(text[pos:]))
        body = ' . '.join(p for p in out if p != "''")
        php = (
            "<?php\n/**\n * Generated by bin/content-to-php.py from the Portuguese source %s\n"
            " * (bin/content-to-php.py render writes it back from this file and the .po):\n"
            " * the blocks with every text translatable (English source, Portuguese in\n"
            " * languages/axellcore-atelier-pt_BR.po). Do not edit by hand.\n *\n"
            " * @package Axellcore_Atelier\n */\n\nnamespace Axellcore_Atelier;\n\n"
            "if ( ! defined( 'ABSPATH' ) ) {\n\texit;\n}\n\n// phpcs:disable Generic.Files.LineLength, WordPress.WP.I18n.NoEmptyStrings\n"
            "return %s;\n" % (name, body)
        )
        path = os.path.join(ROOT, target)
        os.makedirs(os.path.dirname(path), exist_ok=True)
        open(path, 'w', encoding='utf-8').write(php)
        print(target, len(found), 'texts')
    if os.path.exists(os.path.join(SOURCE, EXPERIENCES)):
        build_experiences(en)


def build_experiences(en):
    """content/experiences.php: the experiences, texts in English with _x()."""
    rows = json.load(open(os.path.join(SOURCE, EXPERIENCES), encoding='utf-8'))
    items = []
    for row in rows:
        fields = []
        for key in ('file', 'title', 'description', 'city', 'state', 'draw_date', 'trip_month', 'image_alt'):
            if key in EXPERIENCE_TEXTS:
                value_php = "_x( %s, %s, '%s' )" % (php_str(en[row[key]]), php_str(EXPERIENCE_TEXTS[key]), DOMAIN)
            else:
                value_php = php_str(row[key])
            fields.append("\t\t%s => %s," % (php_str(key), value_php))
        items.append("\tarray(\n%s\n\t)," % '\n'.join(fields))
    php = (
        "<?php\n/**\n * Generated by bin/content-to-php.py from the Portuguese source experiences.json\n"
        " * (bin/content-to-php.py render writes it back from this file and the .po):\n"
        " * the experiences of the landing's Query Loop, texts translatable (English\n"
        " * source, Portuguese in languages/axellcore-atelier-pt_BR.po). Do not edit by hand.\n *\n"
        " * @package Axellcore_Atelier\n */\n\nnamespace Axellcore_Atelier;\n\n"
        "if ( ! defined( 'ABSPATH' ) ) {\n\texit;\n}\n\n"
        "return array(\n%s\n);\n" % '\n'.join(items)
    )
    open(os.path.join(ROOT, 'content', 'experiences.php'), 'w', encoding='utf-8').write(php)
    print('content/experiences.php', len(rows), 'experiences')


def cmd_po():
    import polib
    path = os.path.join(ROOT, 'languages', 'axellcore-atelier-pt_BR.po')
    po = polib.pofile(path, wrapwidth=78)
    index = {(e.msgctxt, e.msgid): e for e in po}
    n = 0
    for (ctx, english), pt in build_pairs().items():
        entry = index.get((ctx, english))
        if entry is None:
            print('missing in the .po (run make-pot and update-po first):', ctx, english[:50])
            continue
        entry.msgstr = pt
        if 'fuzzy' in entry.flags:
            entry.flags.remove('fuzzy')
        n += 1
    po.save()
    print(n, 'entries written')


# ---- render: the generated files + the .po back into the Portuguese sources ----

TOKEN = re.compile(r"""\s*(?:(?P<str>'(?:[^'\\]|\\.)*'|"(?:[^"\\]|\\.)*")|(?P<name>[A-Za-z_][\w:]*)\s*\(|(?P<close>\))|(?P<comma>,)|(?P<join>[.+]))""", re.S)


def unquote(token):
    body = token[1:-1]
    return re.sub(r'\\(.)', lambda m: '\n' if m.group(1) == 'n' else m.group(1), body, flags=re.S)


def block_attr(text):
    """Content_Files::attr(): the text as a JSON string of a block comment, as serialize_block_attributes() writes it."""
    enc = json.dumps(text, ensure_ascii=False)
    for a, b in (('--', '\\u002d\\u002d'), ('<', '\\u003c'), ('>', '\\u003e'), ('&', '\\u0026')):
        enc = enc.replace(a, b)
    # An escaped quote becomes \u0022; the string's own quotes stay.
    return '"' + enc[1:-1].replace('\\"', '\\u0022') + '"'


def parse_expression(text, pt):
    """Evaluates a generated expression: strings joined by . or +, _x( english, context, domain ) and attr( ... ) / Content_Files::attr( ... )."""
    pos = [0]

    def tokens_next():
        m = TOKEN.match(text, pos[0])
        if not m:
            return None
        pos[0] = m.end()
        return m

    def value():
        m = tokens_next()
        if m is None:
            raise SystemExit('render: cannot read near %r' % text[pos[0]:pos[0] + 60])
        if m.group('str'):
            return unquote(m.group('str'))
        name = m.group('name')
        if name == '_x':
            args = []
            while True:
                a = tokens_next()
                if a.group('str'):
                    args.append(unquote(a.group('str')))
                elif a.group('comma'):
                    continue
                elif a.group('close'):
                    break
                else:
                    raise SystemExit('render: unexpected %r in _x()' % a.group(0))
            english, ctx = args[0], args[1]
            if (ctx, english) not in pt:
                raise SystemExit('render: no Portuguese for %r in %r (is the .po complete?)' % (english, ctx))
            return pt[(ctx, english)]
        if name in ('attr', 'Content_Files::attr'):
            inner = value()
            close = tokens_next()
            if not close or not close.group('close'):
                raise SystemExit('render: attr() not closed')
            return block_attr(inner)
        raise SystemExit('render: unknown call %s' % name)

    out = [value()]
    while True:
        save = pos[0]
        m = tokens_next()
        if m is None or not m.group('join'):
            pos[0] = save
            break
        out.append(value())
    if text[pos[0]:].strip():
        raise SystemExit('render: trailing %r' % text[pos[0]:pos[0] + 60])
    return ''.join(out)


def po_map():
    import polib
    po = polib.pofile(os.path.join(ROOT, 'languages', 'axellcore-atelier-pt_BR.po'))
    return {(e.msgctxt, e.msgid): e.msgstr for e in po if e.msgstr and not e.obsolete}


def cmd_render():
    pt = po_map()
    os.makedirs(SOURCE, exist_ok=True)
    for name, (target, _) in FILES.items():
        text = open(os.path.join(ROOT, target), encoding='utf-8').read()
        if target.endswith('.ts'):
            m = re.search(r'template =\n(.*?);\n\t}\n\treturn template', text, flags=re.S)
        else:
            m = re.search(r'return (.*);\n$', text, flags=re.S)
        if not m:
            raise SystemExit('render: no content expression in %s' % target)
        open(os.path.join(SOURCE, name), 'w', encoding='utf-8').write(parse_expression(m.group(1), pt))
        print(os.path.relpath(os.path.join(SOURCE, name), ROOT))
    path = os.path.join(ROOT, 'content', 'experiences.php')
    if os.path.exists(path):
        rows = []
        text = open(path, encoding='utf-8').read()
        for chunk in re.findall(r'\tarray\(\n(.*?)\n\t\),', text, flags=re.S):
            row = {}
            for line in chunk.split('\n'):
                m = re.match(r"\t\t'(\w+)' => (.*),$", line)
                row[m.group(1)] = parse_expression(m.group(2), pt)
            rows.append(row)
        open(os.path.join(SOURCE, EXPERIENCES), 'w', encoding='utf-8').write(json.dumps(rows, ensure_ascii=False, indent=4) + '\n')
        print(os.path.relpath(os.path.join(SOURCE, EXPERIENCES), ROOT))


if __name__ == '__main__':
    {'extract': cmd_extract, 'build': cmd_build, 'po': cmd_po, 'render': cmd_render}[sys.argv[1] if len(sys.argv) > 1 else 'extract']()
