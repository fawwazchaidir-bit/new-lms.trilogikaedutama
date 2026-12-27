#!/usr/bin/env python3
"""Rakit gambar gabungan SEBELUM/SESUDAH (JPEG) untuk dokumen dan PR L-16b dari tangkapan bukti.cjs dan suite `shots`.

Pakai:
  python3 rakit-bukti.py --sebelum <dir bukti.cjs sebelum> --sesudah <dir bukti.cjs sesudah> \
      --desktop-sebelum <dir shots sebelum>/desktop --desktop-sesudah <dir shots sesudah>/desktop --out <dir keluaran> [--batas 150000]

Tiap gambar gabungan dikecilkan/dikompres sampai <= --batas byte (bawaan 150.000; kualitas turun dari 78 ke 68, lalu skala turun). Panel berjudul
merah = SEBELUM (kode dasar 15fe595), hijau = SESUDAH, abu-abu = keterangan tanpa pembanding (fitur baru). Butuh Pillow.
"""
import argparse
import io
import os
import sys

from PIL import Image, ImageDraw, ImageFont

FONT = '/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf'
WARNA = {'S': (176, 40, 40), 'A': (22, 120, 74), 'N': (70, 80, 100)}


def font(ukuran):
    try:
        return ImageFont.truetype(FONT, ukuran)
    except OSError:
        return ImageFont.load_default()


def bungkus(draw, teks, f, lebar):
    kata, baris, cur = teks.split(), [], ''
    for k in kata:
        uji = (cur + ' ' + k).strip()
        if draw.textlength(uji, font=f) <= lebar:
            cur = uji
        else:
            baris.append(cur)
            cur = k
    if cur:
        baris.append(cur)
    return baris


def panel(jalur, jenis, judul, skala, lebar_maks=None):
    im = Image.open(jalur).convert('RGB')
    if lebar_maks and im.width * skala > lebar_maks:
        skala = lebar_maks / im.width
    if skala != 1:
        im = im.resize((max(1, round(im.width * skala)), max(1, round(im.height * skala))), Image.LANCZOS)
    f = font(11 if im.width < 330 else 13)
    d = ImageDraw.Draw(Image.new('RGB', (1, 1)))
    baris = bungkus(d, judul, f, im.width - 10)
    tinggi_judul = 6 + 15 * len(baris)
    kanvas = Image.new('RGB', (im.width, tinggi_judul + im.height), WARNA[jenis])
    dr = ImageDraw.Draw(kanvas)
    for i, b in enumerate(baris):
        dr.text((6, 3 + 15 * i), b, font=f, fill=(255, 255, 255))
    kanvas.paste(im, (0, tinggi_judul))
    return kanvas


def gabung(panels, kolom, jarak=6):
    baris = [panels[i:i + kolom] for i in range(0, len(panels), kolom)]
    lebar = max(sum(p.width for p in b) + jarak * (len(b) - 1) for b in baris)
    tinggi = sum(max(p.height for p in b) for b in baris) + jarak * (len(baris) - 1)
    out = Image.new('RGB', (lebar, tinggi), (225, 228, 235))
    y = 0
    for b in baris:
        x = 0
        for p in b:
            out.paste(p, (x, y))
            x += p.width + jarak
        y += max(p.height for p in b) + jarak
    return out


def simpan_jpeg(im, jalur, batas):
    """Turunkan kualitas (78 -> 68) lalu skala (x0,92 berulang) sampai ukuran berkas <= batas."""
    skala = 1.0
    while True:
        img = im if skala == 1.0 else im.resize((round(im.width * skala), round(im.height * skala)), Image.LANCZOS)
        for q in (78, 74, 70, 68):
            buf = io.BytesIO()
            img.save(buf, 'JPEG', quality=q, optimize=True, progressive=True)
            if buf.tell() <= batas:
                with open(jalur, 'wb') as fh:
                    fh.write(buf.getvalue())
                return q, skala, buf.tell(), img.size
        skala *= 0.92
        if skala < 0.4:
            raise SystemExit(f'tidak muat dalam {batas} B: {jalur}')


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument('--sebelum', required=True)
    ap.add_argument('--sesudah', required=True)
    ap.add_argument('--desktop-sebelum', required=True)
    ap.add_argument('--desktop-sesudah', required=True)
    ap.add_argument('--out', required=True)
    ap.add_argument('--batas', type=int, default=150000)
    a = ap.parse_args()
    os.makedirs(a.out, exist_ok=True)

    def S(n): return os.path.join(a.sebelum, n + '.png')
    def A(n): return os.path.join(a.sesudah, n + '.png')
    def DS(n): return os.path.join(a.desktop_sebelum, '1440x900', n + '.png')
    def DA(n): return os.path.join(a.desktop_sesudah, '1440x900', n + '.png')

    # (berkas, kolom, skala panel, [(jenis, judul, jalur), ...])
    spek = [
        ('pdf-hp-360x640-sebelum-sesudah.jpg', 4, 0.8, [
            ('S', 'SEBELUM 360x640: bar kontrol PDF tertutup bar pelajaran', S('pdf-360x640-awal')),
            ('A', 'SESUDAH 360x640: bar menempel di atas bar pelajaran', A('pdf-360x640-awal')),
            ('S', 'SEBELUM 320x568: bar tertutup', S('pdf-320x568-awal')),
            ('A', 'SESUDAH 320x568: bar terlihat tanpa menggulir', A('pdf-320x568-awal'))]),
        ('pdf-hp-390x844-sebelum-sesudah.jpg', 4, 0.7, [
            ('S', 'SEBELUM 390x844: awal', S('pdf-390x844-awal')),
            ('A', 'SESUDAH 390x844: awal (tinggi mengikuti dokumen)', A('pdf-390x844-awal')),
            ('S', 'SEBELUM: geser kiri 200 px, tetap halaman 1', S('pdf-390x844-geser')),
            ('A', 'SESUDAH: geser kiri 200 px, halaman 2', A('pdf-390x844-geser'))]),
        ('pdf-hp-gestur-sesudah.jpg', 4, 0.8, [
            ('N', 'SESUDAH: halaman 30 dicapai hanya dengan geser kiri', A('pdf-360x640-halaman-terakhir')),
            ('A', 'SESUDAH: ketuk dua kali = 200%', A('pdf-360x640-ketuk-dua')),
            ('A', 'SESUDAH: geser pada 200% menggeser dokumen (halaman tetap)', A('pdf-360x640-zoom-geser')),
            ('A', 'SESUDAH: cubit memperbesar dokumen, bukan halaman web', A('pdf-360x640-cubit'))]),
        ('pdf-hp-layar-penuh-sesudah.jpg', 3, 1.0, [
            ('A', 'SESUDAH: Layar penuh (360x640), petunjuk putar HP', A('pdf-360x640-layar-penuh')),
            ('A', 'SESUDAH: diputar miring saat Layar penuh', A('pdf-640x360-layar-penuh')),
            ('N', 'SESUDAH: HP miring tanpa Layar penuh, bar menempel di dasar', A('pdf-640x360-awal'))]),
        ('pdf-hp-miring-640x360-sebelum-sesudah.jpg', 2, 1.0, [
            ('S', 'SEBELUM 640x360: bar melewati tinggi layar', S('pdf-640x360-awal')),
            ('A', 'SESUDAH 640x360: bar menempel di dasar layar', A('pdf-640x360-awal'))]),
        ('teks-hp-320x568-sebelum-sesudah.jpg', 6, 0.85, [
            ('S', 'SEBELUM: tabel 12 kolom terpotong', S('teks-320x568-tabel')),
            ('S', 'SEBELUM: digulir, SELURUH materi ikut bergeser', S('teks-320x568-tabel-digulir')),
            ('S', 'SEBELUM: tautan panjang', S('teks-320x568-tautan')),
            ('A', 'SESUDAH: tabel di wadahnya sendiri', A('teks-320x568-tabel')),
            ('A', 'SESUDAH: hanya tabel yang bergulir', A('teks-320x568-tabel-digulir')),
            ('A', 'SESUDAH: tautan dipatahkan', A('teks-320x568-tautan'))]),
        ('teks-hp-390x844-sebelum-sesudah.jpg', 6, 0.62, [
            ('S', 'SEBELUM 390x844: tabel terpotong', S('teks-390x844-tabel')),
            ('S', 'SEBELUM: digulir, seluruh materi ikut bergeser', S('teks-390x844-tabel-digulir')),
            ('S', 'SEBELUM: tautan terpotong', S('teks-390x844-tautan')),
            ('A', 'SESUDAH: tabel di wadahnya sendiri', A('teks-390x844-tabel')),
            ('A', 'SESUDAH: hanya tabel yang bergulir', A('teks-390x844-tabel-digulir')),
            ('A', 'SESUDAH: tautan dipatahkan', A('teks-390x844-tautan'))]),
        ('tugas-hp-390x844-sebelum-sesudah.jpg', 6, 0.62, [
            ('S', 'SEBELUM: zona unggah', S('tugas-390x844-kosong')),
            ('S', 'SEBELUM: foto dipilih (tanpa umpan balik)', S('tugas-390x844-foto-dipilih')),
            ('S', 'SEBELUM: unggahan berjalan (bilah tanpa angka)', S('tugas-390x844-kemajuan')),
            ('A', 'SESUDAH: zona unggah + teks bantu baru', A('tugas-390x844-kosong')),
            ('A', 'SESUDAH: foto dipilih (nama, ukuran, pratinjau)', A('tugas-390x844-foto-dipilih')),
            ('A', 'SESUDAH: kemajuan nyata + Batalkan', A('tugas-390x844-kemajuan'))]),
        ('tugas-hp-galat-390x844-sebelum-sesudah.jpg', 4, 0.8, [
            ('S', 'SEBELUM: foto JPG ditolak server (sesudah Kirim)', S('tugas-390x844-foto-kirim')),
            ('S', 'SEBELUM: 13 MB gagal diunggah; pesan tidak menyebut sebabnya ("wajib diisi")', S('tugas-390x844-galat-13mb')),
            ('A', 'SESUDAH: SVG ditolak di browser', A('tugas-390x844-galat-svg')),
            ('A', 'SESUDAH: 13 MB ditolak di browser, 0 unggahan', A('tugas-390x844-galat-13mb'))]),
        ('akhir-hp-390x844-sebelum-sesudah.jpg', 4, 0.8, [
            ('S', 'SEBELUM: Tugas Akhir, foto dipilih', S('akhir-390x844-foto-dipilih')),
            ('A', 'SESUDAH: Tugas Akhir, foto dipilih (kartu + pratinjau)', A('akhir-390x844-foto-dipilih')),
            ('S', 'SEBELUM: 13 MB gagal diunggah ("File tugas wajib diupload.")', S('akhir-390x844-galat-13mb')),
            ('A', 'SESUDAH: 13 MB ditolak di browser', A('akhir-390x844-galat-13mb'))]),
        ('desktop-1440x900-pdf-teks-sebelum-sesudah.jpg', 2, 0.5, [
            ('S', 'SEBELUM: PDF 30 halaman 1440x900', DS('pdf30')),
            ('A', 'SESUDAH: PDF 30 halaman (0 piksel beda)', DA('pdf30')),
            ('S', 'SEBELUM: materi teks 1440x900', DS('teks')),
            ('A', 'SESUDAH: materi teks (0 piksel beda)', DA('teks'))]),
        ('desktop-1440x900-tugas-akhir-sebelum-sesudah.jpg', 2, 0.5, [
            ('S', 'SEBELUM: tugas harian 1440x900', DS('tugas')),
            ('A', 'SESUDAH: tugas harian (beda: satu baris teks bantu baru)', DA('tugas')),
            ('S', 'SEBELUM: Tugas Akhir, formulir', DS('akhir_form')),
            ('A', 'SESUDAH: Tugas Akhir, formulir (0 piksel beda)', DA('akhir_form'))]),
    ]
    ringkas = []
    for nama, kolom, skala, daftar in spek:
        ada = [(j, t, p) for j, t, p in daftar if os.path.exists(p)]
        if len(ada) != len(daftar):
            hilang = [p for _, _, p in daftar if not os.path.exists(p)]
            print(f'LEWATI {nama}: tangkapan hilang {hilang}', file=sys.stderr)
            continue
        panels = [panel(p, j, t, skala) for j, t, p in daftar]
        gab = gabung(panels, kolom)
        q, sk, b, uk = simpan_jpeg(gab, os.path.join(a.out, nama), a.batas)
        ringkas.append((nama, b, q, sk, uk))
        print(f'{nama}: {b} B (kualitas {q}, skala {sk:.2f}, {uk[0]}x{uk[1]})')
    print(f'total {sum(r[1] for r in ringkas)} B dalam {len(ringkas)} berkas')


if __name__ == '__main__':
    main()
