#!/usr/bin/env python3
"""Ringkas dua audit.json (SEBELUM dan SESUDAH; keluaran audit HP L-16: audit-hp.cjs / audit.cjs L-16b) menjadi satu JSON kecil untuk bukti PR.

Pakai:
  python3 ringkas-audit.py <audit-sebelum.json> <audit-sesudah.json> --out audit-ringkas.json [--md ringkasan.md]

Isi JSON: `syarat` (syarat lulus instruksi L-16 bagian 9 butir 2, dihitung dari data: scrollWidth dokumen <= lebar layar, clip = 0,
inp<16 = 0 di bawah 1024 px, tanpa galat JS), `umum` (per ukuran per halaman: docW, W, tinggi, nclip, hs, s24, s44, inp, noname, galatJS;
sebelum dan sesudah), `pdf` (halaman pdf30: tinggi viewer, bar kontrol, terjangkau tanpa gulir, Hand Tool, Layar penuh), `teks` dan `unggah`.
"""
import argparse
import json

BARIS = ['pdf30', 'pdf1', 'teks', 'tugas', 'tugas_pending', 'tugas_graded', 'akhir', 'akhir_pending', 'akhir_graded']


def umum(m):
    return {
        'docW': m['docW'], 'W': m['W'], 'tinggi': m['h'], 'nclip': m['nclip'], 'hs': len(m['hs']), 's24': m['s24'], 's44': m['s44'],
        'inp16': m['inp'], 'noname': m['noname'], 'galatJS': len(m.get('errs', [])) + len(m.get('cerrs', [])),
    }


def pdf(m):
    p = m.get('pdf') or {}
    if not p:
        return None
    return {
        'tinggiViewer': p.get('viewerH'), 'h85vh': bool(p.get('viewerClass85vh')), 'barAtas': (p.get('bar') or {}).get('top'),
        'barBawah': (p.get('bar') or {}).get('bottom'), 'barPosisi': (p.get('bar') or {}).get('position'),
        'barTerlihatTanpaGulir': (p.get('bar') or {}).get('inViewportNoScroll'),
        'nextTerjangkau': (p.get('next') or {}).get('reachable'), 'prevTerjangkau': (p.get('prev') or {}).get('reachable'),
        'nextUkuran': '%sx%s' % ((p.get('next') or {}).get('w'), (p.get('next') or {}).get('h')),
        'areaGulirVertikal': p.get('nVerticalScrollers'), 'handToolTampak': p.get('handToolVisible'), 'tombolLayarPenuh': p.get('fullscreenBtn'),
        'kanvasCss': '%sx%s' % ((p.get('canvas') or {}).get('cssW'), (p.get('canvas') or {}).get('cssH')),
    }


def teks(m):
    t = m.get('text') or {}
    if not t:
        return None
    return {
        'hurufProsePx': t.get('proseFontPx'), 'halamanBisaDigeser': t.get('xScrollablePage'), 'docOverflow': t.get('docOverflow'),
        'tabel': [{'lebar': x.get('w'), 'wadah': x.get('wrapper')} for x in t.get('tables', [])],
        'pre': [{'lebar': x.get('w'), 'scrollW': x.get('scrollW')} for x in t.get('pres', [])],
        'tautan': [{'lebar': x.get('w'), 'overflowWrap': x.get('owrap')} for x in t.get('links', [])],
        'iframe': t.get('iframes'), 'elemenMelewatiTepi': t.get('overflowOutsideScroller'),
    }


def unggah(m):
    u = m.get('upload') or []
    return [{'accept': x.get('accept'), 'capture': x.get('capture'), 'area': x.get('areaBox'), 'areaOk48': x.get('areaOk48'), 'teksBantu': x.get('helper')} for x in u] or None


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument('sebelum')
    ap.add_argument('sesudah')
    ap.add_argument('--out', required=True)
    ap.add_argument('--md')
    a = ap.parse_args()
    S = json.load(open(a.sebelum))
    A = json.load(open(a.sesudah))
    hasil = {'meta': {'sebelum': S['meta'], 'sesudah': A['meta']}, 'umum': {}, 'pdf': {}, 'teks': {}, 'unggah': {}}
    pelanggaran = {'docW>W': [], 'nclip>0': [], 'inp16>0 (<1024 px)': [], 'galatJS>0': []}
    n = 0
    for ukuran, hal in A['results'].items():
        w = int(ukuran.split('x')[0])
        hasil['umum'][ukuran] = {}
        for nama, m in hal.items():
            b = S['results'].get(ukuran, {}).get(nama)
            if m.get('err'):
                continue
            n += 1
            sesudah = umum(m)
            hasil['umum'][ukuran][nama] = {'sebelum': umum(b) if b and not b.get('err') else None, 'sesudah': sesudah}
            if sesudah['docW'] > sesudah['W']: pelanggaran['docW>W'].append(f'{ukuran}/{nama}')
            if sesudah['nclip'] > 0: pelanggaran['nclip>0'].append(f'{ukuran}/{nama}')
            if w < 1024 and sesudah['inp16'] > 0: pelanggaran['inp16>0 (<1024 px)'].append(f'{ukuran}/{nama}')
            if sesudah['galatJS'] > 0: pelanggaran['galatJS>0'].append(f'{ukuran}/{nama}')
            if nama == 'pdf30':
                hasil['pdf'][ukuran] = {'sebelum': pdf(b) if b else None, 'sesudah': pdf(m)}
            if nama == 'teks':
                hasil['teks'][ukuran] = {'sebelum': teks(b) if b else None, 'sesudah': teks(m)}
            if nama in ('tugas', 'tugas_pending_form', 'akhir_form'):
                hasil['unggah'].setdefault(ukuran, {})[nama] = {'sebelum': unggah(b) if b else None, 'sesudah': unggah(m)}
    hasil['syarat'] = {'halamanDiukur': n, 'lulus': all(not v for v in pelanggaran.values()), 'pelanggaran': pelanggaran}
    json.dump(hasil, open(a.out, 'w'), indent=1, ensure_ascii=False)
    print(f'{a.out}: {n} halaman x ukuran; syarat lulus = {hasil["syarat"]["lulus"]}; pelanggaran = {pelanggaran}')
    if a.md:
        L = ['| Ukuran | Viewer (tinggi px) | Bar kontrol y (atas..bawah) | Terlihat dan terjangkau tanpa gulir | Area gulir vertikal | Hand Tool |', '|---|---|---|---|---|---|']
        for u, v in hasil['pdf'].items():
            s, t = v['sebelum'], v['sesudah']
            ok = lambda x: 'ya' if x['barTerlihatTanpaGulir'] and x['nextTerjangkau'] and x['prevTerjangkau'] else 'TIDAK'
            L.append(f"| {u} | {s['tinggiViewer']} -> {t['tinggiViewer']} | {s['barAtas']}..{s['barBawah']} ({s['barPosisi']}) -> {t['barAtas']}..{t['barBawah']} ({t['barPosisi']}) | {ok(s)} -> {ok(t)} | {s['areaGulirVertikal']} -> {t['areaGulirVertikal']} | {'tampak' if s['handToolTampak'] else 'tersembunyi'} -> {'tampak' if t['handToolTampak'] else 'tersembunyi'} |")
        open(a.md, 'w').write('\n'.join(L) + '\n')


if __name__ == '__main__':
    main()
