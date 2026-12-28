// Panel admin: editor Trix (materi teks, artikel Pusat Bantuan) dan SortableJS (urutan pelajaran).
// Dulu dimuat dari CDN (unpkg dan jsdelivr) tanpa cadangan; kini dibundel lewat Vite (versi sama: trix 2.0.8, sortablejs 1.15.0)
// dan hanya dimuat oleh layouts/admin, bukan situs publik atau kelas.
//
// Modul Vite bersifat defer: berjalan SESUDAH dokumen selesai diurai tetapi SEBELUM DOMContentLoaded, dan Livewire (@livewireScripts) baru
// memulai Alpine pada DOMContentLoaded. Jadi `Sortable` dan elemen <trix-editor> sudah ada sebelum x-init Blade mana pun berjalan.
import Trix from 'trix';
import Sortable from 'sortablejs';

window.Trix = Trix;
window.Sortable = Sortable;
