# Menyandingkan tangkapan layar PNG (keluaran shots.cjs) menjadi lembar bukti JPEG kecil. Pakai (python3 -I, Pillow):
#   python3 -I docs/paket-e/harness-l8/rakit-bukti.py <direktori-png> <direktori-jpeg>
# Lembar: konfirmasi (HP | desktop | gelap), susulan (HP | desktop | gelap), varian (tanpa lampiran | paket), data panjang dan tanpa style (bila PNG uji
# tekanan ada), dan gambar diblokir (bila gambar-diblokir-desktop.png dari gambar-diblokir.cjs ada di <direktori-png>). Semua lembar diperkecil ke 80 persen
# (SKALA) dan disimpan pada kualitas 42 supaya seluruh isi folder bukti (termasuk tiga JPEG panel admin buatan harness lain) tetap sekitar 900.000 byte.
# Keluaran dapat diulang dari kode yang sama: berkas hasil identik byte demi byte dengan yang dikomit.
import os
import sys

from PIL import Image, ImageDraw, ImageFont

if len(sys.argv) < 3:
    sys.exit('pakai: python3 -I rakit-bukti.py <direktori-png> <direktori-jpeg>')
png, out = sys.argv[1], sys.argv[2]
os.makedirs(out, exist_ok=True)
GAP, PAD, LABEL = 24, 24, 34
SKALA = 0.8
KUALITAS = 42
BATAS_TOTAL = 900_000


def huruf(ukuran):
    for jalur in ('/usr/share/fonts/opentype/inter/Inter-SemiBold.otf', '/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf'):
        if os.path.exists(jalur):
            return ImageFont.truetype(jalur, ukuran)
    return ImageFont.load_default()


def buka(nama, lebar_target=None):
    im = Image.open(os.path.join(png, nama)).convert('RGB')
    lebar = round((lebar_target or im.width) * SKALA)
    if im.width != lebar:
        im = im.resize((lebar, round(im.height * lebar / im.width)), Image.LANCZOS)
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
    kanvas.save(os.path.join(out, berkas), 'JPEG', quality=KUALITAS, optimize=True, progressive=True, subsampling=2)


lembar([('HP 375 px (DPR 2, diperkecil)', 'pendaftaran-terkonfirmasi-mobile.png', 375), ('Desktop 700 px', 'pendaftaran-terkonfirmasi-desktop.png', None), ('Mode gelap', 'pendaftaran-terkonfirmasi-gelap.png', None)], 'konfirmasi-hp-desktop-gelap.jpg')
lembar([('HP 375 px (DPR 2, diperkecil)', 'kwitansi-susulan-mobile.png', 375), ('Desktop 700 px', 'kwitansi-susulan-desktop.png', None), ('Mode gelap', 'kwitansi-susulan-gelap.png', None)], 'kwitansi-susulan-hp-desktop-gelap.jpg')
lembar([('Tanpa lampiran, akun baru', 'pendaftaran-terkonfirmasi-tanpa-lampiran-desktop.png', None), ('Paket (3 kelas)', 'pendaftaran-terkonfirmasi-bundel-desktop.png', None)], 'varian-tanpa-lampiran-dan-paket.jpg')

# Uji tekanan ronde 2 (RE-2, RE-5, RE-6): email 48 karakter dan judul 108 huruf tanpa spasi di HP 375 px, dan email 48 karakter di HP 375 px TANPA blok
# <style> (tangkapan 320 px juga dibuat dan diukur oleh gerbang, tetapi kolom sempit itu memecah angka nominal sehingga tidak dipakai di lembar). Hanya dibuat bila PNG-nya ada (render-l8.php --varian, lalu shots.cjs untuk v-email-48 dan v-judul-108, dan shots.cjs ... tanpa-style).
if all(os.path.exists(os.path.join(png, n)) for n in ('v-email-48-mobile.png', 'v-judul-108-mobile.png', 'v-email-48-tanpa-style-375.png')):
    lembar([('Email 48 karakter, HP 375', 'v-email-48-mobile.png', 375), ('Judul 108 huruf, HP 375', 'v-judul-108-mobile.png', 375), ('Tanpa style, HP 375', 'v-email-48-tanpa-style-375.png', 375)], 'data-panjang-dan-tanpa-style-hp.jpg')

# Simulasi klien yang memblokir gambar jarak jauh (satu tampilan, tanpa label): hanya dibuat bila PNG-nya ada.
diblokir = os.path.join(png, 'gambar-diblokir-desktop.png')
if os.path.exists(diblokir):
    gb = Image.open(diblokir).convert('RGB')
    gb = gb.resize((round(gb.width * SKALA), round(gb.height * SKALA)), Image.LANCZOS)
    gb.save(os.path.join(out, 'gambar-diblokir.jpg'), 'JPEG', quality=KUALITAS, optimize=True, progressive=True, subsampling=2)

total = 0
for nama in sorted(os.listdir(out)):
    if nama.endswith('.jpg'):
        ukuran = os.path.getsize(os.path.join(out, nama))
        total += ukuran
        print(nama, ukuran, 'byte')
print('TOTAL', total, 'byte', '(<= 900 KB)' if total <= BATAS_TOTAL else '(MELEBIHI 900 KB)')
