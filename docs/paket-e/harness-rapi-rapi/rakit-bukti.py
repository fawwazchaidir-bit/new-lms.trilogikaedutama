#!/usr/bin/env python3
"""Rapi-rapi: sandingkan tangkapan layar SEBELUM | SESUDAH (keluaran bukti.cjs) menjadi satu JPEG kecil per adegan.

pakai: python3 rakit-bukti.py <dir-png> <dir-jpeg> [--kualitas 68]
  <dir-png>/sebelum/<adegan>.png dan <dir-png>/sesudah/<adegan>.png  ->  <dir-jpeg>/<adegan>-sebelum-sesudah.jpg
Tiap panel diberi judul (SEBELUM aed5efe | SESUDAH) dan keterangan angka dari KETERANGAN di bawah; gambar HP dipotong ke bagian yang relevan dan
diperkecil supaya total berkas kecil. Alat: Pillow.
"""
import os
import sys
from PIL import Image, ImageDraw, ImageFont

# adegan -> (keterangan SEBELUM, keterangan SESUDAH, kotak potong (kiri, atas, kanan, bawah) dalam piksel asli atau None, skala)
KETERANGAN = {
    'k1-posttest-jaringan-lambat': ('700 ms sesudah ketukan, jaringan 3000 ms: masih 3/12', '700 ms sesudah ketukan: sudah 4/12, pilihan tampak dipilih', (0, 0, 780, 1250), 0.62),
    'a2-admin-360': ('lebar isi 304 px (padding 28 px)', 'lebar isi 328 px (padding 16 px)', None, 0.62),
    'a4-hapus-gambar': ('tombol hapus gambar 24x24 px', 'tombol hapus gambar 44x44 px, menutup 9% gambar', (0, 250, 780, 1250), 0.62),
    'a5-nilai-tugas': ('kotak info menempel ke isian (jarak 0 px)', 'jarak kotak info ke isian 24 px, form membungkus semuanya', (0, 0, 780, 1688), 0.55),
    'a6-hitung-ulang': ('Hitung Ulang 37x32 px (bingkai merah = kotak sentuh)', 'Hitung Ulang 61x44 px (bingkai merah = kotak sentuh)', (0, 1150, 780, 1688), 0.8),
    'b1-kurikulum-seret': ('SortableJS dari CDN (dijawab dari npm di harness)', 'SortableJS dari bundel lokal Vite', (0, 150, 780, 1250), 0.62),
    'a3-fokus-papan-ketik-1440': ('Tab ke baris pelajaran: tombol aksi tetap tersembunyi', 'Tab ke baris pelajaran: tombol Pratinjau/Ubah/Hapus tampak', (240, 120, 1440, 330), 0.62),
    'b1-modal-trix-1440': ('Trix dari CDN (dijawab dari npm di harness)', 'Trix dari bundel lokal Vite', None, 0.45),
}


def font(ukuran):
    for jalur in ('/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf', '/usr/share/fonts/dejavu/DejaVuSans.ttf'):
        if os.path.exists(jalur):
            return ImageFont.truetype(jalur, ukuran)
    return ImageFont.load_default()


def panel(img, judul, ket, kotak, skala):
    if kotak:
        img = img.crop((kotak[0], kotak[1], min(kotak[2], img.width), min(kotak[3], img.height)))
    img = img.resize((max(1, int(img.width * skala)), max(1, int(img.height * skala))), Image.LANCZOS)
    f, f2 = font(15), font(13)
    kepala = 52
    kanvas = Image.new('RGB', (img.width, img.height + kepala), 'white')
    d = ImageDraw.Draw(kanvas)
    d.text((8, 5), judul, fill=(20, 20, 20), font=f)
    d.text((8, 28), ket, fill=(90, 90, 90), font=f2)
    kanvas.paste(img, (0, kepala))
    return kanvas


def main():
    arg = [a for a in sys.argv[1:] if not a.startswith('--')]
    if len(arg) < 2:
        print(__doc__)
        sys.exit(2)
    kualitas = int(sys.argv[sys.argv.index('--kualitas') + 1]) if '--kualitas' in sys.argv else 68
    src, dst = arg[0], arg[1]
    os.makedirs(dst, exist_ok=True)
    total = 0
    for nama, (ks, kk, kotak, skala) in KETERANGAN.items():
        a, b = os.path.join(src, 'sebelum', nama + '.png'), os.path.join(src, 'sesudah', nama + '.png')
        if not (os.path.exists(a) and os.path.exists(b)):
            print('LEWAT (tak ada pasangan):', nama)
            continue
        pa = panel(Image.open(a).convert('RGB'), 'SEBELUM (aed5efe)', ks, kotak, skala)
        pb = panel(Image.open(b).convert('RGB'), 'SESUDAH (rapi-rapi)', kk, kotak, skala)
        tinggi = max(pa.height, pb.height)
        k = Image.new('RGB', (pa.width + pb.width + 12, tinggi), (200, 200, 200))
        k.paste(pa, (0, 0))
        k.paste(pb, (pa.width + 12, 0))
        out = os.path.join(dst, nama + '-sebelum-sesudah.jpg')
        k.save(out, 'JPEG', quality=kualitas, optimize=True)
        total += os.path.getsize(out)
        print(f'{os.path.getsize(out) / 1024:7.1f} KiB  {out}  ({k.width}x{k.height})')
    print(f'total {total / 1024:.1f} KiB')


if __name__ == '__main__':
    main()
