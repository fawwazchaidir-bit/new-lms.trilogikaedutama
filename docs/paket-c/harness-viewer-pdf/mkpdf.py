from reportlab.lib.pagesizes import A4
from reportlab.pdfgen import canvas
from PIL import Image, ImageDraw
im = Image.new("RGB", (2400, 1200), "white"); d = ImageDraw.Draw(im)
for i in range(0, 2400, 40): d.line([(i, 0), (2400 - i, 1200)], fill=(30, 60, 160), width=2)
d.rectangle([100, 100, 2300, 1100], outline=(200, 30, 30), width=4); im.save("fig300.png")
c = canvas.Canvas("sample.pdf", pagesize=A4); W, H = A4
c.setFont("Helvetica-Bold", 22); c.drawString(50, H - 70, "Modul 3 - Pelayanan Prima")
c.setFont("Helvetica", 10.5); y = H - 110
for i in range(22):
    c.drawString(50, y, f"{i+1}. Teks isi materi ukuran kecil: pelanggan, standar layanan, SOP, komunikasi efektif 0123456789."); y -= 15
c.setFont("Helvetica", 7); c.drawString(50, y - 5, "Catatan kaki 7pt: teks kecil harus tetap tajam saat dibaca di layar.")
c.drawImage("fig300.png", 50, 120, width=495, height=247); c.showPage(); c.save()
# 60 halaman
c = canvas.Canvas("multi.pdf", pagesize=A4)
for p in range(60):
    c.setFont("Helvetica-Bold", 22); c.drawString(50, H - 70, f"Halaman {p+1} dari 60")
    c.setFont("Helvetica", 10.5); y = H - 110
    for i in range(40):
        c.drawString(50, y, f"Baris {i+1} halaman {p+1}: teks materi, standar layanan, SOP, komunikasi efektif."); y -= 15
    c.drawImage("fig300.png", 50, 80, width=495, height=200); c.showPage()
c.save()
