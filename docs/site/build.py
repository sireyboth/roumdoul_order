"""Builds the "Roumdoul Order Guide" page from docs/how-it-works.md.

Converts only the Markdown this doc uses (headings, paragraphs, lists, tables, quotes,
mermaid / plain code fences, inline code / bold / strike) and wraps it in the page template.
Usage: python3 build.py <doc.md> <out.html>
"""
import html
import re
import sys

src, out = sys.argv[1], sys.argv[2]
lines = open(src, encoding="utf-8").read().splitlines()


def inline(text: str) -> str:
    """Inline Markdown → HTML, escaping everything else."""
    parts = re.split(r"(`[^`]+`)", text)
    res = []
    for p in parts:
        if p.startswith("`") and p.endswith("`") and len(p) > 1:
            res.append(f"<code>{html.escape(p[1:-1])}</code>")
            continue
        p = html.escape(p, quote=False)
        p = re.sub(r"\*\*(.+?)\*\*", r"<strong>\1</strong>", p)
        p = re.sub(r"~~(.+?)~~", r"<s>\1</s>", p)
        p = re.sub(r"(?<![\w*])\*(?!\s)(.+?)(?<!\s)\*(?![\w*])", r"<em>\1</em>", p)
        res.append(p)
    return "".join(res)


def slug(text: str) -> str:
    return re.sub(r"[^a-z0-9]+", "-", text.lower()).strip("-")


body, toc = [], []
title, intro_done = None, False
i = 0
while i < len(lines):
    line = lines[i]

    if line.startswith("```"):
        lang = line[3:].strip()
        block = []
        i += 1
        while i < len(lines) and not lines[i].startswith("```"):
            block.append(lines[i])
            i += 1
        i += 1
        code = html.escape("\n".join(block), quote=False)
        if lang == "mermaid":
            body.append(f'<figure class="diagram"><pre class="mermaid">{code}</pre></figure>')
        else:
            body.append(f"<pre class=\"code\"><code>{code}</code></pre>")
        continue

    if line.startswith("# "):
        title = line[2:].strip()
        i += 1
        continue

    m = re.match(r"^(##+) (.+)$", line)
    if m:
        level, text = len(m.group(1)), m.group(2).strip()
        sid = slug(text)
        if level == 2:
            num = re.match(r"^(\d+)\.\s*(.+)$", text)
            label = num.group(2) if num else text
            toc.append((sid, num.group(1) if num else "", label))
            n = f'<span class="sec-num">{num.group(1)}</span>' if num else ""
            body.append(f'</section><section id="{sid}" class="sec"><h2>{n}{inline(label)}</h2>')
        else:
            body.append(f'<h{level} id="{sid}">{inline(text)}</h{level}>')
        i += 1
        continue

    if line.strip() == "---":
        i += 1
        continue

    if line.startswith("|"):
        rows = []
        while i < len(lines) and lines[i].startswith("|"):
            rows.append([c.strip() for c in lines[i].strip().strip("|").split("|")])
            i += 1
        head, data = rows[0], [r for r in rows[2:]]
        t = ['<div class="table-wrap"><table><thead><tr>']
        t += [f"<th>{inline(c)}</th>" for c in head]
        t.append("</tr></thead><tbody>")
        for r in data:
            t.append("<tr>" + "".join(f"<td>{inline(c)}</td>" for c in r) + "</tr>")
        t.append("</tbody></table></div>")
        body.append("".join(t))
        continue

    if line.startswith("> "):
        quote = []
        while i < len(lines) and lines[i].startswith(">"):
            quote.append(lines[i].lstrip("> ").strip())
            i += 1
        text = " ".join(q for q in quote if q)
        if "VS Code" not in text:  # editor tips are for the repo copy only
            body.append(f'<p class="note">{inline(text)}</p>')
        continue

    if re.match(r"^\s*(\d+\.|-) ", line):
        ordered = bool(re.match(r"^\d+\.", line))
        items, cur = [], None
        while i < len(lines) and (re.match(r"^\s*(\d+\.|-) ", lines[i]) or (lines[i].startswith("   ") and lines[i].strip())):
            l = lines[i]
            top = re.match(r"^(\d+\.|-) (.+)$", l)
            sub = re.match(r"^\s+(\d+\.|-) (.+)$", l)
            if top:
                cur = [top.group(2), []]
                items.append(cur)
            elif sub and cur:
                cur[1].append(sub.group(2))
            elif cur:
                cur[0] += " " + l.strip()
            i += 1
        tag = "ol" if ordered else "ul"
        out_items = []
        for text, subs in items:
            s = "".join(f"<li>{inline(x)}</li>" for x in subs)
            out_items.append(f"<li>{inline(text)}{f'<ul>{s}</ul>' if s else ''}</li>")
        body.append(f"<{tag}>{''.join(out_items)}</{tag}>")
        continue

    if line.strip():
        para = [line.strip()]
        i += 1
        while i < len(lines) and lines[i].strip() and not re.match(r"^(#|```|\||>|---|\s*(\d+\.|-) )", lines[i]):
            para.append(lines[i].strip())
            i += 1
        cls = "" if intro_done else ' class="lede"'
        intro_done = True
        body.append(f"<p{cls}>{inline(' '.join(para))}</p>")
        continue

    i += 1

content = "".join(body)
content = '<section class="sec intro">' + content + "</section>"
content = content.replace('<section class="sec intro"></section>', "")

nav = "".join(f'<li><a href="#{sid}"><span class="toc-num">{num}</span>{html.escape(label)}</a></li>' for sid, num, label in toc)

template = open(sys.argv[3] if len(sys.argv) > 3 else __file__.replace("build.py", "template.html"), encoding="utf-8").read()
page = template.replace("{{TITLE}}", html.escape(title or "Roumdoul Order")).replace("{{NAV}}", nav).replace("{{CONTENT}}", content)
open(out, "w", encoding="utf-8").write(page)
print(f"wrote {out}: {len(toc)} sections, {content.count('class=\"mermaid\"')} diagrams")
