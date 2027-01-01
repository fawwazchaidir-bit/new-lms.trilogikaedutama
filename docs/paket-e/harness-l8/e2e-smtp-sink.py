# Penangkap SMTP lokal untuk bukti perilaku L-8 email (e2e-alur.php). Hanya untuk uji lokal; tidak meneruskan email ke mana pun.
#   python3 -I docs/paket-e/harness-l8/e2e-smtp-sink.py <port> <direktori-keluaran>
# Mendengarkan di 127.0.0.1:<port>, menerima SMTP polos (tanpa TLS dan tanpa autentikasi), menyimpan tiap pesan sebagai msg-NNNN.eml dan menambah
# satu baris ringkasan ke index.jsonl: penerima, subjek, lampiran (nama, tipe, ukuran, apakah diawali %PDF-, sha256), ada tidaknya bagian
# teks dan HTML, dan isi teks polos (untuk asersi kalimat); isi lampiran disimpan di samping pesan untuk diperiksa pdfinfo. Dipakai sebagai pengganti MAIL_MAILER=log: mailer log DITOLAK jalur kwitansi
# (MAILER_TIDAK_NYATA) karena menulis lampiran PDF ke log, sedangkan SMTP sungguhan ke penangkap ini memakai transport yang sama dengan produksi.
# Hentikan dengan SIGTERM (e2e-alur.php yang menghentikannya, berdasarkan PID yang ia mulai sendiri).
import email
import email.policy
import hashlib
import json
import os
import socketserver
import sys
import threading

if len(sys.argv) < 3:
    sys.exit('pakai: python3 -I e2e-smtp-sink.py <port> <direktori-keluaran>')
PORT = int(sys.argv[1])
OUT = os.path.abspath(sys.argv[2])
os.makedirs(OUT, exist_ok=True)
KUNCI = threading.Lock()


def ringkas(raw: bytes, penerima: list, pengirim: str, nomor: int) -> dict:
    pesan = email.message_from_bytes(raw, policy=email.policy.default)
    lampiran = []
    for urut, bagian in enumerate(pesan.iter_attachments(), start=1):
        isi = bagian.get_payload(decode=True) or b''
        # Lampiran disimpan di kotak masuk uji (direktori sementara) supaya e2e-alur.php dapat memeriksanya dengan pdfinfo.
        berkas = f'msg-{nomor:04d}-lampiran-{urut}.bin'
        with open(os.path.join(OUT, berkas), 'wb') as f:
            f.write(isi)
        lampiran.append({
            'berkas': berkas,
            'nama': bagian.get_filename(),
            'tipe': bagian.get_content_type(),
            'ukuran': len(isi),
            'awalan_pdf': isi.startswith(b'%PDF-'),
            'akhiran_eof': isi.rstrip().endswith(b'%%EOF'),
            'sha256': hashlib.sha256(isi).hexdigest(),
        })
    teks = pesan.get_body(preferencelist=('plain',))
    html = pesan.get_body(preferencelist=('html',))
    return {
        'dari': pengirim,
        'kepada': penerima,
        'subjek': str(pesan['Subject'] or ''),
        'lampiran': lampiran,
        'ada_teks': teks is not None,
        'ada_html': html is not None,
        'teks': teks.get_content() if teks is not None else '',
        'html_panjang': len(html.get_content()) if html is not None else 0,
    }


class Penangani(socketserver.StreamRequestHandler):
    def kirim(self, baris: str) -> None:
        self.wfile.write((baris + '\r\n').encode('latin-1'))
        self.wfile.flush()

    def handle(self) -> None:
        self.kirim('220 penangkap-l8 ESMTP')
        pengirim, penerima = '', []
        while True:
            baris = self.rfile.readline()
            if not baris:
                return
            perintah = baris.decode('latin-1').rstrip('\r\n')
            atas = perintah.upper()
            if atas.startswith(('EHLO', 'HELO')):
                self.kirim('250-penangkap-l8')
                self.kirim('250 8BITMIME')
            elif atas.startswith('MAIL FROM'):
                pengirim = perintah.split(':', 1)[1].strip().strip('<>').split('>')[0].split(' ')[0]
                penerima = []
                self.kirim('250 OK')
            elif atas.startswith('RCPT TO'):
                penerima.append(perintah.split(':', 1)[1].strip().strip('<>').split('>')[0].split(' ')[0])
                self.kirim('250 OK')
            elif atas == 'DATA':
                self.kirim('354 Akhiri dengan <CRLF>.<CRLF>')
                potongan = []
                while True:
                    isi = self.rfile.readline()
                    if not isi:
                        return
                    if isi in (b'.\r\n', b'.\n'):
                        break
                    potongan.append(isi[1:] if isi.startswith(b'..') else isi)
                raw = b''.join(potongan)
                with KUNCI:
                    nomor = len([f for f in os.listdir(OUT) if f.endswith('.eml')]) + 1
                    with open(os.path.join(OUT, f'msg-{nomor:04d}.eml'), 'wb') as f:
                        f.write(raw)
                    ringkasan = ringkas(raw, penerima, pengirim, nomor)
                    ringkasan['no'] = nomor
                    with open(os.path.join(OUT, 'index.jsonl'), 'a', encoding='utf-8') as f:
                        f.write(json.dumps(ringkasan, ensure_ascii=False) + '\n')
                self.kirim('250 OK diterima')
                pengirim, penerima = '', []
            elif atas == 'RSET':
                pengirim, penerima = '', []
                self.kirim('250 OK')
            elif atas == 'NOOP':
                self.kirim('250 OK')
            elif atas == 'QUIT':
                self.kirim('221 Sampai jumpa')
                return
            else:
                self.kirim('502 Perintah tidak dikenal')


class Server(socketserver.ThreadingTCPServer):
    allow_reuse_address = True
    daemon_threads = True


with Server(('127.0.0.1', PORT), Penangani) as server:
    print(f'penangkap SMTP L-8 di 127.0.0.1:{PORT}, keluaran {OUT}', flush=True)
    server.serve_forever()
