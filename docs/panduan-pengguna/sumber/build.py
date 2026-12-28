import html, os, sys
from content import BOOKS

G = os.path.dirname(os.path.abspath(__file__)) + '/'
CSS = open(G + 'style.css').read()


def esc(s):
    # teks boleh memuat <b>, <i>, <code> dari konten kita sendiri
    return s


def block(b):
    k = b[0]
    if k == 'p':
        return f'<p>{esc(b[1])}</p>'
    if k == 'steps':
        return '<ol class="steps">' + ''.join(f'<li>{esc(x)}</li>' for x in b[1]) + '</ol>'
    if k == 'list':
        return '<ul>' + ''.join(f'<li>{esc(x)}</li>' for x in b[1]) + '</ul>'
    if k == 'img':
        cls = 'fig phone' if ('hp' in b[1] or 'm-' in b[1]) else 'fig'
        return f'<figure class="{cls}"><img src="img/{b[1]}"><figcaption>{esc(b[2])}</figcaption></figure>'
    if k == 'img2':
        return ('<div class="pair">' + ''.join(f'<figure class="fig"><img src="img/{p}"><figcaption>{esc(c)}</figcaption></figure>' for p, c in b[1]) + '</div>')
    if k in ('tip', 'warn', 'note'):
        label = {'tip': 'Tips', 'warn': 'Penting', 'note': 'Catatan'}[k]
        return f'<div class="box {k}"><b>{label}.</b> {esc(b[1])}</div>'
    if k == 'table':
        h = ''.join(f'<th>{x}</th>' for x in b[1])
        rows = ''.join('<tr>' + ''.join(f'<td>{esc(c)}</td>' for c in r) + '</tr>' for r in b[2])
        return f'<table><thead><tr>{h}</tr></thead><tbody>{rows}</tbody></table>'
    if k == 'h3':
        return f'<h3>{b[1]}</h3>' if b[1] else ''
    if k == 'break':
        return '<div class="pb"></div>'
    raise ValueError(k)


def build(key):
    bk = BOOKS[key]
    toc = ''.join(f'<li><span class="n">{i+1:02d}</span>{s["title"]}</li>' for i, s in enumerate(bk['sections']))
    body = ''
    for i, s in enumerate(bk['sections']):
        body += f'<section class="sec"><div class="sec-head"><span class="sec-n">{i+1:02d}</span><h2>{s["title"]}</h2></div>'
        if s.get('lead'):
            body += f'<p class="lead">{s["lead"]}</p>'
        body += ''.join(block(b) for b in s['blocks']) + '</section>'
    doc = f'''<!DOCTYPE html><html lang="id"><head><meta charset="utf-8"><title>{bk["title"]}</title><style>{CSS}</style></head><body>
<div class="cover" style="--c1:{bk['c1']};--c2:{bk['c2']}">
  <div class="brand">TRILOGIKA EDUTAMA · LMS</div>
  <div class="cover-main"><div class="kicker">Buku Panduan Pengguna</div><h1>{bk["title"]}</h1><p>{bk["subtitle"]}</p></div>
  <div class="cover-foot"><div>lms.trilogikaedutama.id</div><div>Edisi Desember 2026 · Versi aplikasi f86ff86</div></div>
</div>
<div class="toc"><h2>Daftar Isi</h2><ol>{toc}</ol>
<div class="box note"><b>Tentang gambar di buku ini.</b> Semua tangkapan layar diambil dari aplikasi LMS yang sama dengan yang dipakai sekarang, tetapi memakai <b>data contoh</b>. Nama orang, email, perusahaan, dan nomor transaksi di gambar adalah <b>samaran</b>, bukan data peserta asli.</div>
{bk.get('intro_box','')}
</div>
{body}
<div class="end"><p>Butuh bantuan lebih lanjut? Buka <b>Pusat Bantuan</b> di lms.trilogikaedutama.id/help-center atau hubungi admin Trilogika Edutama.</p></div>
</body></html>'''
    out = G + f'{key}.html'
    open(out, 'w').write(doc)
    return out


if __name__ == '__main__':
    for k in (sys.argv[1:] or BOOKS.keys()):
        print(build(k))
