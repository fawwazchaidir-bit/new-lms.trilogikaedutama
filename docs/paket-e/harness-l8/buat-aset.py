# Membuat ulang tiga aset email (logo, centang lunas, ikon PDF) dari logo milik repo (public/img/trilogika.png) dan dua ikon sederhana.
# Hanya untuk developer: berkas hasilnya sudah dikomit di public/img/email, jadi skrip ini tidak perlu dijalankan saat rilis.
#   python3 -I docs/paket-e/harness-l8/buat-aset.py <direktori-keluaran>      (Pillow; tanpa jaringan)
# Logo: trilogika.png diubah ukuran ke 192x192 dan DASARNYA diberi cakram putih (interior logo asli transparan, sehingga marun di atas navy atau
# latar gelap tidak terbaca). Lingkaran marun, tulisan "TRILOGIKA EDUTAMA", dan huruf tsf tidak diubah. Semua berkas dikuantisasi ke 128 warna.
import os
import sys

from PIL import Image, ImageDraw, ImageFont

if len(sys.argv) < 2:
    sys.exit('pakai: python3 -I buat-aset.py <direktori-keluaran>')
RAIZ = os.path.abspath(os.path.join(os.path.dirname(os.path.abspath(__file__)), '..', '..', '..'))
OUT = sys.argv[1]
os.makedirs(OUT, exist_ok=True)
SS = 4  # supersampling


def huruf_tebal(ukuran):
    for jalur in ('/usr/share/fonts/opentype/inter/Inter-Bold.otf', '/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf'):
        if os.path.exists(jalur):
            return ImageFont.truetype(jalur, ukuran)
    return ImageFont.load_default()


def logo_cakram(ukuran=192):
    sumber = Image.open(os.path.join(RAIZ, 'public/img/trilogika.png')).convert('RGBA')
    besar = ukuran * SS
    pelat = Image.new('RGBA', (besar, besar), (0, 0, 0, 0))
    d = ImageDraw.Draw(pelat)
    d.ellipse((0, 0, besar - 1, besar - 1), fill=(255, 255, 255, 255))
    dalam = int(besar * 0.96)
    logo = sumber.resize((dalam, dalam), Image.LANCZOS)
    geser = (besar - dalam) // 2
    pelat.alpha_composite(logo, (geser, geser))
    return pelat.resize((ukuran, ukuran), Image.LANCZOS)


def centang(ukuran=112):
    besar = ukuran * SS
    im = Image.new('RGBA', (besar, besar), (0, 0, 0, 0))
    d = ImageDraw.Draw(im)
    # cincin luar lembut (hijau terang, transparan) lalu cakram hijau
    d.ellipse((0, 0, besar - 1, besar - 1), fill=(52, 211, 153, 60))
    m = int(besar * 0.11)
    d.ellipse((m, m, besar - 1 - m, besar - 1 - m), fill=(30, 158, 87, 255))
    # tanda centang putih, ujung bulat
    titik = [(0.30, 0.52), (0.44, 0.65), (0.71, 0.37)]
    titik = [(x * besar, y * besar) for x, y in titik]
    w = int(besar * 0.085)
    d.line(titik, fill=(255, 255, 255, 255), width=w, joint='curve')
    for x, y in (titik[0], titik[-1]):
        d.ellipse((x - w / 2, y - w / 2, x + w / 2, y + w / 2), fill=(255, 255, 255, 255))
    return im.resize((ukuran, ukuran), Image.LANCZOS)


def ikon_pdf(ukuran=88):
    besar = ukuran * SS
    im = Image.new('RGBA', (besar, besar), (0, 0, 0, 0))
    d = ImageDraw.Draw(im)
    # lembar dokumen dengan sudut terlipat
    kiri, atas, kanan, bawah = int(besar * .17), int(besar * .06), int(besar * .83), int(besar * .94)
    lipat = int(besar * .22)
    d.rounded_rectangle((kiri, atas, kanan, bawah), radius=int(besar * .07), fill=(140, 28, 28, 255))
    d.polygon([(kanan - lipat, atas), (kanan + 1, atas), (kanan + 1, atas + lipat)], fill=(0, 0, 0, 0))
    d.polygon([(kanan - lipat, atas), (kanan, atas + lipat), (kanan - lipat, atas + lipat)], fill=(226, 156, 156, 255))
    # tulisan "PDF"
    font = huruf_tebal(int(besar * .22))
    kotak = d.textbbox((0, 0), 'PDF', font=font)
    lebar_teks = kotak[2] - kotak[0]
    d.text(((kiri + kanan) / 2 - lebar_teks / 2 - kotak[0], bawah - int(besar * .30) - kotak[1]), 'PDF', font=font, fill=(255, 255, 255, 255))
    # tiga garis teks samar di atas tulisan
    for i, lebar in enumerate((0.38, 0.38, 0.24)):
        y = atas + int(besar * (.30 + i * .095))
        d.rounded_rectangle((kiri + int(besar * .09), y, kiri + int(besar * .09) + int(besar * lebar), y + int(besar * .035)), radius=int(besar * .015), fill=(255, 255, 255, 120))
    return im.resize((ukuran, ukuran), Image.LANCZOS)


for nama, im in (('logo-trilogika.png', logo_cakram()), ('centang-lunas.png', centang()), ('ikon-pdf.png', ikon_pdf())):
    im = im.quantize(colors=128, method=Image.FASTOCTREE, dither=Image.NONE)
    im.save(os.path.join(OUT, nama), optimize=True)
    print(nama, im.size, os.path.getsize(os.path.join(OUT, nama)), 'byte')
