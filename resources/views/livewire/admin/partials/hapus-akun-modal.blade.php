{{-- L-18b: konfirmasi hapus permanen. Tombol nonaktif di browser hanya kenyamanan; email dicocokkan lagi di server (HapusAkunAman). --}}
<div wire:key="modal-hapus-akun-{{ $hapusId }}" class="fixed inset-0 z-50 overflow-y-auto" aria-labelledby="judul-hapus-akun" role="dialog" aria-modal="true"
    x-data="{ ketikan: '', target: @js($hapusEmail) }">
    <div class="flex items-end justify-center min-h-screen pt-4 px-4 pb-20 text-center sm:block sm:p-0 max-lg:!flex max-lg:items-center max-lg:!min-h-full max-lg:p-0">
        <div class="fixed inset-0 bg-gray-500 bg-opacity-75 transition-opacity" aria-hidden="true" wire:click="batalHapus"></div>

        <span class="hidden sm:inline-block sm:align-middle sm:h-screen max-lg:!hidden" aria-hidden="true">&#8203;</span>

        <form wire:submit="hapusPermanen" autocomplete="off"
            class="inline-block align-bottom bg-white rounded-2xl text-left overflow-hidden shadow-xl transform transition-all sm:my-8 sm:align-middle sm:max-w-lg w-full modal-hp max-lg:rounded-none">
            <div class="bg-white px-4 pt-5 pb-4 sm:p-6 sm:pb-4 space-y-4">
                <h3 class="text-lg leading-6 font-medium text-gray-900" id="judul-hapus-akun">Hapus akun permanen</h3>
                <p class="text-sm text-gray-600">Akun <strong>{{ $hapusNama }}</strong> akan dihapus dari sistem. <strong class="text-red-600">Tindakan ini tidak bisa dibatalkan.</strong></p>
                <div>
                    <label for="konfirmasi-email-hapus" class="block text-sm font-medium text-gray-700 mb-1">Ketik <strong class="break-all">{{ $hapusEmail }}</strong> untuk melanjutkan</label>
                    <input id="konfirmasi-email-hapus" type="text" inputmode="email" name="konfirmasi-email-hapus" autocomplete="off" autocapitalize="none" spellcheck="false"
                        data-lpignore="true" data-1p-ignore data-bwignore x-model="ketikan" wire:model="konfirmasiEmail"
                        class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-indigo-500 focus:border-indigo-500 text-sm">
                    @error('konfirmasiEmail') <span class="text-red-500 text-xs" role="alert">{{ $message }}</span> @enderror
                </div>
            </div>
            <div class="bg-gray-50 px-4 py-3 sm:px-6 sm:flex sm:flex-row-reverse gap-2 modal-hp-foot">
                <button type="submit" x-bind:disabled="ketikan.trim().toLowerCase() !== target.toLowerCase()" wire:loading.attr="disabled"
                    class="w-full inline-flex justify-center rounded-lg border border-transparent shadow-sm px-4 py-2 bg-red-600 text-base font-medium text-white hover:bg-red-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-red-500 disabled:opacity-50 disabled:cursor-not-allowed sm:ml-3 sm:w-auto sm:text-sm">
                    Hapus permanen
                </button>
                <button wire:click="batalHapus" type="button"
                    class="mt-3 w-full inline-flex justify-center rounded-lg border border-gray-300 shadow-sm px-4 py-2 bg-white text-base font-medium text-gray-700 hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-indigo-500 sm:mt-0 sm:ml-3 sm:w-auto sm:text-sm">
                    Batal
                </button>
            </div>
        </form>
    </div>
</div>
