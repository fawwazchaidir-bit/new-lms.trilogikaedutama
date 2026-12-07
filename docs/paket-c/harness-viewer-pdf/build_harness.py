import re, sys
src = sys.stdin.read(); out = sys.argv[1]
start = src.index('<div class="bg-white rounded-2xl shadow-sm border border-gray-200 overflow-hidden h-[85vh] w-full relative"')
end = src.index("@push('scripts')", start)
markup = re.sub(r"\{\{ route\('lesson\.document', \$activeLesson\) \}\}", "__SRC__", src[start:end])
js_start = src.index("<script>", src.index("pdf.min.js", end)) + len("<script>")
js = src[js_start:src.index("</script>", js_start)]
js = js.replace("https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.worker.min.js", "/node_modules/pdfjs-dist/build/pdf.worker.min.js")
html = f"""<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<link rel="stylesheet" href="/app.css"><style>[x-cloak]{{display:none!important}}</style></head>
<body class="bg-gray-50"><div class="p-4 lg:p-8" id="wrap">{markup}</div>
<script src="/node_modules/pdfjs-dist/build/pdf.min.js"></script>
<script>{js}</script>
<script>
 // hitung pendaftaran/pelepasan listener keydown
 window.__kd = {{ add: 0, remove: 0 }};
 const _a = document.addEventListener.bind(document), _r = document.removeEventListener.bind(document);
 document.addEventListener = (t, ...r) => {{ if (t === 'keydown') window.__kd.add++; return _a(t, ...r); }};
 document.removeEventListener = (t, ...r) => {{ if (t === 'keydown') window.__kd.remove++; return _r(t, ...r); }};
 window.__dialogs = 0; window.alert = () => {{ window.__dialogs++; }};
 const u = new URLSearchParams(location.search).get('pdf') || '/sample.pdf';
 const root = document.querySelector('[x-data]');
 if (root.hasAttribute('data-src')) root.setAttribute('data-src', u);
 else root.setAttribute('x-init', "init('" + u + "')");
</script>
<script defer src="/node_modules/alpinejs/dist/cdn.min.js"></script></body></html>"""
open(out, "w").write(html)
