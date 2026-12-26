# Pembuat berkas unggah uji L-16b bagian B (tugas): foto JPG/PNG dengan ukuran di sekitar batas 10 MB, dan berkas yang HARUS ditolak.
# Semua isi sintetis (tanpa data pribadi). Berkas hasil TIDAK dikomit (puluhan MB).
#   python3 docs/paket-e/harness-l16b/make-uploads.py [direktori-keluaran]      (bawaan: /tmp/l16b-uploads; butuh Pillow dan numpy)
import os, sys, struct
import numpy as np
from PIL import Image, ImageDraw
D = os.path.abspath(sys.argv[1]) if len(sys.argv) > 1 else '/tmp/l16b-uploads'
os.makedirs(D, exist_ok=True)
rng = np.random.default_rng(16)

def scene(w, h, noise=0, label=''):
    y, x = np.mgrid[0:h, 0:w]
    r = (60 + 120 * x / w).astype(np.float32); g = (90 + 100 * y / h).astype(np.float32); b = (180 - 90 * x / w).astype(np.float32)
    a = np.stack([r, g, b], -1)
    if noise: a += rng.normal(0, noise, a.shape)
    im = Image.fromarray(np.clip(a, 0, 255).astype('uint8'))
    d = ImageDraw.Draw(im)
    for i in range(12):
        x0, y0 = int(rng.integers(0, w)), int(rng.integers(0, h)); s = int(rng.integers(w // 20, w // 6))
        d.ellipse([x0, y0, x0 + s, y0 + s], outline=(255, 255, 255), width=max(2, w // 400))
    d.rectangle([w // 10, h // 10, w - w // 10, h - h // 10], outline=(255, 255, 0), width=max(3, w // 300))
    d.text((w // 8, h // 8), label or f'Foto uji {w}x{h}', fill=(255, 255, 255))
    return im

def save(name, im, **kw):
    p = os.path.join(D, name); im.save(p, **kw); print(name, os.path.getsize(p)); return p

def pad_to(path, target):
    cur = os.path.getsize(path)
    assert cur <= target, (path, cur, target)
    with open(path, 'ab') as f: f.write(b'\0' * (target - cur))   # data setelah EOI diabaikan pembaca gambar
    print(os.path.basename(path), '->', os.path.getsize(path))

save('foto-kecil.jpg', scene(1200, 900, 4, 'Foto kecil 1200x900'), quality=85)
save('foto-kamera.jpg', scene(4000, 3000, 22, 'Foto kamera 4000x3000'), quality=92)
save('foto.png', scene(800, 600, 0, 'PNG 800x600'))
save('foto-lebar.png', scene(3000, 2000, 6, 'PNG besar 3000x2000'))
for name, size in [('foto-6mb.jpg', 6 * 1024 * 1024), ('foto-10mb-pas.jpg', 10 * 1024 * 1024), ('foto-10mb-lebih1.jpg', 10 * 1024 * 1024 + 1),
                   ('foto-11mb.jpg', 11 * 1024 * 1024), ('foto-13mb.jpg', 13 * 1024 * 1024)]:
    p = save(name, scene(1600, 1200, 8, name), quality=85); pad_to(p, size)
# Berkas yang HARUS ditolak
open(os.path.join(D, 'gambar.svg'), 'w').write('<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10"><script>alert(1)</script><rect width="10" height="10"/></svg>')
Image.new('P', (20, 20), 3).save(os.path.join(D, 'animasi.gif'))
open(os.path.join(D, 'halaman.html'), 'w').write('<html><body><script>alert(1)</script></body></html>')
open(os.path.join(D, 'shell.php'), 'w').write('<?php echo "uji"; ?>\n')
open(os.path.join(D, 'shell-samaran.jpg'), 'w').write('<?php echo "uji"; ?>\n')           # PHP bernama .jpg
open(os.path.join(D, 'html-samaran.png'), 'w').write('<html><script>alert(1)</script></html>')
# JPEG sah yang disisipi PHP di ujung (polyglot sederhana): tetap lolos cek MIME sebagai gambar
j = os.path.join(D, 'polyglot.jpg'); scene(200, 150, 0, 'polyglot').save(j, quality=80)
open(j, 'ab').write(b'<?php echo "uji"; ?>')
# HEIC SINTETIS (hanya kepala ISO-BMFF 'ftypheic'; BUKAN foto iPhone asli): untuk melihat respons server terhadap HEIC
open(os.path.join(D, 'foto-sintetis.heic'), 'wb').write(struct.pack('>I', 24) + b'ftypheic' + b'\0\0\0\0' + b'mif1heic' + b'\0' * 200)

# PDF sah berbagai ukuran (objek acak yang tidak dirujuk menambah ukuran; tetap PDF sah) dan ZIP kecil
def pdf_sah(nama, target):
    isi = b'%PDF-1.4\n1 0 obj\n<< /Type /Catalog /Pages 2 0 R >>\nendobj\n2 0 obj\n<< /Type /Pages /Kids [3 0 R] /Count 1 >>\nendobj\n3 0 obj\n<< /Type /Page /Parent 2 0 R /MediaBox [0 0 200 200] >>\nendobj\n'
    isi += b'4 0 obj\n<< /Length ' + str(max(0, target - len(isi) - 120)).encode() + b' >>\nstream\n' + rng.integers(0, 256, max(0, target - len(isi) - 120), dtype=np.uint8).tobytes() + b'\nendstream\nendobj\n'
    isi += b'trailer\n<< /Root 1 0 R /Size 5 >>\n%%EOF\n'
    open(os.path.join(D, nama), 'wb').write(isi); print(nama, len(isi))
pdf_sah('pdf-kecil.pdf', 4 * 1024)
pdf_sah('pdf-4mb.pdf', 4 * 1024 * 1024)
pdf_sah('pdf-6mb.pdf', 6 * 1024 * 1024)
import zipfile
with zipfile.ZipFile(os.path.join(D, 'jawaban.zip'), 'w') as z:
    z.writestr('jawaban.txt', 'jawaban uji')
print('selesai ->', D)
