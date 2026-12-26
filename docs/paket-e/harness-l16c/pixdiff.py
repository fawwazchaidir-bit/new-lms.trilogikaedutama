#!/usr/bin/env python3
"""L-16c: bandingkan dua direktori tangkapan layar PNG (nama berkas sama; keluaran shoot.cjs) per piksel.

pakai: python3 pixdiff.py <dirA-sebelum> <dirB-sesudah> [--tol N] [--diff-dir DIR] [--json hasil.json]
  (kolom MAD = rata-rata selisih per piksel, 0-255, atas seluruh halaman: ukuran "seberapa jauh", bukan "berapa piksel")
  --tol N      selisih per kanal (0-255) yang masih dianggap SAMA (bawaan 0 = harus identik; 8-12 menyerap aliasing/antialias gambar WebP vs PNG)
  --mask F     berkas JSON {"<ukuran>/<halaman>.png": [[x0,y0,x1,y1], ...]}: kotak yang DIABAIKAN (isi acak atau pencacah waktu, mis. angka acak Dashboard Admin dan hitung mundur halaman pembayaran)
  --common     hanya berkas yang ada di KEDUA direktori (abaikan HILANG/BARU; berguna bila SESUDAH hanya sebagian halaman)
  --diff-dir   tulis gambar selisih (merah = beda, redup = sama) untuk berkas yang berbeda
Alat: Pillow + numpy (tanpa pixelmatch). Keluar: tabel per berkas (piksel berbeda, persen, kotak pembatas selisih, ukuran bila tak sama) dan ringkasan.
Berkas ada di A tapi tak ada di B (atau sebaliknya) dilaporkan sebagai HILANG / BARU. Ukuran gambar beda (tinggi halaman berubah) = UKURAN (dibandingkan pada irisan kiri-atas bersama).
"""
import json, os, sys
import numpy as np
from PIL import Image

def parse(argv):
    pos, opt, i = [], {}, 0
    while i < len(argv):
        if argv[i].startswith('--'):
            opt[argv[i][2:]] = argv[i + 1] if i + 1 < len(argv) and not argv[i + 1].startswith('--') else True
            i += 2 if (i + 1 < len(argv) and not argv[i + 1].startswith('--')) else 1
        else:
            pos.append(argv[i]); i += 1
    return pos, opt

def listing(d):
    out = {}
    for root, _, files in os.walk(d):
        for f in files:
            if f.lower().endswith('.png'):
                p = os.path.join(root, f); out[os.path.relpath(p, d)] = p
    return out

def main():
    pos, opt = parse(sys.argv[1:])
    if len(pos) < 2:
        print(__doc__); sys.exit(2)
    a, b = listing(pos[0]), listing(pos[1])
    tol = int(opt.get('tol', 0)); dd = opt.get('diff-dir')
    mask = json.load(open(opt['mask'])) if opt.get('mask') else {}
    rows, nsame, ndiff = [], 0, 0
    for rel in sorted(set(a) | set(b)):
        if opt.get('common') and (rel not in a or rel not in b): continue
        if rel not in b: rows.append({'file': rel, 'status': 'HILANG', 'note': 'ada di sebelum, tak ada di sesudah'}); ndiff += 1; continue
        if rel not in a: rows.append({'file': rel, 'status': 'BARU', 'note': 'tak ada di sebelum'}); ndiff += 1; continue
        ia = np.asarray(Image.open(a[rel]).convert('RGBA'), dtype=np.int16)
        ib = np.asarray(Image.open(b[rel]).convert('RGBA'), dtype=np.int16)
        size_diff = ia.shape != ib.shape
        h, w = min(ia.shape[0], ib.shape[0]), min(ia.shape[1], ib.shape[1])
        selisih = np.abs(ia[:h, :w] - ib[:h, :w])
        mad = float(selisih[..., :3].mean())                  # MAD: rata-rata selisih absolut kanal R,G,B (0-255), SEBELUM topeng dan toleransi
        d = selisih.max(axis=2) > tol
        for (x0, y0, x1, y1) in mask.get(rel.replace(os.sep, '/'), []):
            d[max(0, y0):y1 + 1, max(0, x0):x1 + 1] = False
        n = int(d.sum())
        row = {'file': rel, 'size_a': f'{ia.shape[1]}x{ia.shape[0]}', 'size_b': f'{ib.shape[1]}x{ib.shape[0]}', 'diff_px': n, 'pct': round(100.0 * n / max(1, h * w), 4), 'mad': round(mad, 3)}
        if n:
            ys, xs = np.where(d); row['bbox'] = [int(xs.min()), int(ys.min()), int(xs.max()), int(ys.max())]
        if size_diff: row['status'] = 'UKURAN'
        else: row['status'] = 'SAMA' if n == 0 else 'BEDA'
        if row['status'] == 'SAMA': nsame += 1
        else: ndiff += 1
        if dd and row['status'] in ('BEDA', 'UKURAN') and n:
            os.makedirs(os.path.dirname(os.path.join(dd, rel)), exist_ok=True)
            vis = (ib[:h, :w, :3] * 0.25 + 191).astype(np.uint8); vis[d] = [255, 0, 0]
            Image.fromarray(vis).save(os.path.join(dd, rel))
        rows.append(row)
    print(f"{'berkas':44} {'status':7} {'A':>10} {'B':>10} {'px beda':>9} {'%':>8} {'MAD':>6}  bbox")
    for r in rows:
        if r['status'] in ('HILANG', 'BARU'): print(f"{r['file']:44} {r['status']:7} {r['note']}"); continue
        print(f"{r['file']:44} {r['status']:7} {r['size_a']:>10} {r['size_b']:>10} {r['diff_px']:>9} {r['pct']:>8} {r['mad']:>6}  {r.get('bbox','')}")
    print(f"\nRINGKASAN: {nsame} sama, {ndiff} beda/hilang/baru, dari {len(rows)} berkas (toleransi per kanal = {tol})")
    if opt.get('json'):
        json.dump({'tol': tol, 'same': nsame, 'different': ndiff, 'files': rows}, open(opt['json'], 'w'), indent=1)

if __name__ == '__main__':
    main()
