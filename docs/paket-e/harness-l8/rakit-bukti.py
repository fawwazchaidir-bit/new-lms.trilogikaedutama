# Menyandingkan tangkapan layar PNG (keluaran shots.cjs) menjadi lembar bukti JPEG kecil. Pakai (python3 -I, Pillow):
#   python3 -I docs/paket-e/harness-l8/rakit-bukti.py <direktori-png> <direktori-jpeg>
# Lembar: konfirmasi (HP | desktop | gelap), susulan (HP | desktop | gelap), varian (tanpa lampiran | paket), dan gambar diblokir (bila
# gambar-diblokir-desktop.png dari gambar-diblokir.cjs ada di <direktori-png>). Total ditargetkan < 800.000 byte. Keluaran dapat diulang:
# dari kode yang sama, keempat berkas identik byte demi byte dengan yang dikomit.
import os
import sys

from PIL import Image, ImageDraw, ImageFont

if len(sys.argv) < 3:
    sys.exit('pakai: python3 -I rakit-bukti.py <direktori-png> <direktori-jpeg>')
png, out = sys.argv[1], sys.argv[2]
os.makedirs(out, exist_ok=True)
GAP, PAD, LABEL = 24, 24, 34


def huruf(ukuran):
    for jalur in ('/usr/share/fonts/opentype/inter/Inter-SemiBold.otf', '/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf'):
        if os.path.exists(jalur):
            return ImageFont.truetype(jalur, ukuran)
    return ImageFont.load_default()


def buka(nama, lebar_target=None):
    im = Image.open(os.path.join(png, nama)).convert('RGB')
    if lebar_target and im.width != lebar_target:
        im = im.resize((lebar_target, round(im.height * lebar_target / im.width)), Image.LANCZOS)
    return im


def lembar(kolom, berkas):
    ims = [(lab, buka(n, w)) for lab, n, w in kolom]
    tinggi = max(i.height for _, i in ims)
    lebar = PAD * 2 + sum(i.width for _, i in ims) + GAP * (len(ims) - 1)
    kanvas = Image.new('RGB', (lebar, tinggi + PAD * 2 + LABEL), (226, 231, 237))
    d = ImageDraw.Draw(kanvas)
    f = huruf(20)
    x = PAD
    for lab, i in ims:
        d.text((x, PAD - 4), lab, fill=(60, 72, 88), font=f)
        kanvas.paste(i, (x, PAD + LABEL - 10))
        x += i.width + GAP
    kanvas.save(os.path.join(out, berkas), 'JPEG', quality=50, optimize=True, progressive=True, subsampling=2)


lembar([('HP 375 px (DPR 2, diperkecil)', 'pendaftaran-terkonfirmasi-mobile.png', 375), ('Desktop 700 px', 'pendaftaran-terkonfirmasi-desktop.png', None), ('Mode gelap', 'pendaftaran-terkonfirmasi-gelap.png', None)], 'konfirmasi-hp-desktop-gelap.jpg')
lembar([('HP 375 px (DPR 2, diperkecil)', 'kwitansi-susulan-mobile.png', 375), ('Desktop 700 px', 'kwitansi-susulan-desktop.png', None), ('Mode gelap', 'kwitansi-susulan-gelap.png', None)], 'kwitansi-susulan-hp-desktop-gelap.jpg')
lembar([('Tanpa lampiran, akun baru', 'pendaftaran-terkonfirmasi-tanpa-lampiran-desktop.png', None), ('Paket (3 kelas)', 'pendaftaran-terkonfirmasi-bundel-desktop.png', None)], 'varian-tanpa-lampiran-dan-paket.jpg')

# Simulasi klien yang memblokir gambar jarak jauh (satu tampilan, tanpa label): hanya dibuat bila PNG-nya ada.
diblokir = os.path.join(png, 'gambar-diblokir-desktop.png')
if os.path.exists(diblokir):
    Image.open(diblokir).convert('RGB').save(os.path.join(out, 'gambar-diblokir.jpg'), 'JPEG', quality=50, optimize=True, progressive=True, subsampling=2)

total = 0
for nama in sorted(os.listdir(out)):
    if nama.endswith('.jpg'):
        ukuran = os.path.getsize(os.path.join(out, nama))
        total += ukuran
        print(nama, ukuran, 'byte')
print('TOTAL', total, 'byte', '(< 800 KB)' if total < 800_000 else '(MELEBIHI 800 KB)')
