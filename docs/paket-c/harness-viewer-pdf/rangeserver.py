import http.server, os, re, json, sys
LOG = []
class H(http.server.SimpleHTTPRequestHandler):
    def log_message(self, *a): pass
    def do_GET(self):
        path = self.path.split('?')[0]
        if path == '/__log':
            b = json.dumps(LOG).encode(); self.send_response(200); self.send_header('Content-Type','application/json'); self.send_header('Content-Length',str(len(b))); self.end_headers(); self.wfile.write(b); return
        if path == '/__reset': LOG.clear(); self.send_response(204); self.end_headers(); return
        fp = self.translate_path(path)
        if path.endswith('.pdf') and os.path.isfile(fp):
            size = os.path.getsize(fp); rng = self.headers.get('Range')
            LOG.append({'path': path, 'range': rng})
            data = open(fp,'rb').read()
            if rng:
                m = re.match(r'bytes=(\d+)-(\d*)', rng); a = int(m.group(1)); b = int(m.group(2)) if m.group(2) else size-1; b=min(b,size-1)
                chunk = data[a:b+1]; self.send_response(206); self.send_header('Content-Range', f'bytes {a}-{b}/{size}')
            else:
                chunk = data; self.send_response(200)
            self.send_header('Content-Type','application/pdf'); self.send_header('Accept-Ranges','bytes'); self.send_header('Content-Length', str(len(chunk))); self.end_headers(); self.wfile.write(chunk); return
        return super().do_GET()
http.server.ThreadingHTTPServer(('127.0.0.1', 8765), H).serve_forever()
