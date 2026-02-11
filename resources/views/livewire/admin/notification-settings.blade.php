<div>
    {{-- Flash Message --}}
    @if (session()->has('success'))
        <div class="mb-6 p-4 bg-green-50 border border-green-200 text-green-700 rounded-lg flex items-center gap-2">
            <svg class="w-5 h-5 flex-shrink-0" fill="currentColor" viewBox="0 0 20 20">
                <path fill-rule="evenodd"
                    d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z"
                    clip-rule="evenodd" />
            </svg>
            {{ session('success') }}
        </div>
    @endif

    <div class="mb-6 grid grid-cols-1 lg:grid-cols-2 gap-8">

        {{-- Left Column: Notification Toggles --}}
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
            <div class="px-6 py-5 border-b border-gray-100 bg-gradient-to-r from-cyan-50 to-blue-50">
                <h3 class="text-lg font-semibold text-gray-900 flex items-center gap-2">
                    <svg class="w-5 h-5 text-cyan-600" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9" />
                    </svg>
                    Jenis Notifikasi
                </h3>
                <p class="text-sm text-gray-500 mt-1">Aktifkan atau nonaktifkan notifikasi per jenis</p>
            </div>
            <div class="divide-y divide-gray-100">
                @foreach($toggleSettings as $setting)
                    @php $isOn = $settings[$setting->key] ?? false; @endphp
                    <div class="px-6 py-4 flex items-center justify-between hover:bg-gray-50 transition-colors">
                        <div class="flex items-center gap-3 flex-1 pr-4">
                            <div
                                class="w-8 h-8 rounded-lg flex items-center justify-center flex-shrink-0 {{ $isOn ? 'bg-green-100' : 'bg-red-100' }}">
                                @if($isOn)
                                    <svg class="w-4 h-4 text-green-600" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5"
                                            d="M5 13l4 4L19 7" />
                                    </svg>
                                @else
                                    <svg class="w-4 h-4 text-red-500" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5"
                                            d="M6 18L18 6M6 6l12 12" />
                                    </svg>
                                @endif
                            </div>
                            <div>
                                <p class="text-sm font-medium text-gray-900">{{ $setting->label }}</p>
                                <p class="text-xs text-gray-500 mt-0.5">{{ $setting->description }}</p>
                            </div>
                        </div>
                        <div class="flex items-center gap-2 flex-shrink-0">
                            <span
                                class="text-xs font-semibold min-w-[28px] text-right {{ $isOn ? 'text-green-600' : 'text-red-500' }}">
                                {{ $isOn ? 'ON' : 'OFF' }}
                            </span>
                            <button wire:click="toggleSetting('{{ $setting->key }}')"
                                class="relative inline-flex h-7 w-14 cursor-pointer rounded-full border-2 border-transparent transition-colors duration-300 ease-in-out focus:outline-none focus:ring-2 focus:ring-cyan-500 focus:ring-offset-2 {{ $isOn ? 'bg-green-500' : 'bg-gray-300' }}"
                                role="switch" aria-checked="{{ $isOn ? 'true' : 'false' }}"
                                title="{{ $isOn ? 'Klik untuk nonaktifkan' : 'Klik untuk aktifkan' }}">
                                <span
                                    class="pointer-events-none inline-block h-6 w-6 transform rounded-full bg-white shadow-md ring-0 transition duration-300 ease-in-out {{ $isOn ? 'translate-x-7' : 'translate-x-0' }}"></span>
                            </button>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>

        {{-- Right Column: Reminder Configuration --}}
        <div class="space-y-6">
            {{-- Reminder Settings --}}
            <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
                <div class="px-6 py-5 border-b border-gray-100 bg-gradient-to-r from-amber-50 to-orange-50">
                    <h3 class="text-lg font-semibold text-gray-900 flex items-center gap-2">
                        <svg class="w-5 h-5 text-amber-600" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                        </svg>
                        Pengaturan Reminder
                    </h3>
                    <p class="text-sm text-gray-500 mt-1">Konfigurasi frekuensi dan waktu pengiriman reminder</p>
                </div>
                <div class="p-6 space-y-5">
                    {{-- Reminder Master Toggle --}}
                    @php $reminderOn = $settings['reminder_enabled'] ?? false; @endphp
                    <div
                        class="flex items-center justify-between p-4 rounded-lg {{ $reminderOn ? 'bg-green-50 border border-green-200' : 'bg-red-50 border border-red-200' }}">
                        <div class="flex items-center gap-3">
                            <div
                                class="w-10 h-10 rounded-full flex items-center justify-center {{ $reminderOn ? 'bg-green-500' : 'bg-red-400' }}">
                                @if($reminderOn)
                                    <svg class="w-5 h-5 text-white" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5"
                                            d="M5 13l4 4L19 7" />
                                    </svg>
                                @else
                                    <svg class="w-5 h-5 text-white" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5"
                                            d="M6 18L18 6M6 6l12 12" />
                                    </svg>
                                @endif
                            </div>
                            <div>
                                <p class="text-sm font-semibold {{ $reminderOn ? 'text-green-800' : 'text-red-800' }}">
                                    Reminder Otomatis {{ $reminderOn ? 'AKTIF' : 'NONAKTIF' }}
                                </p>
                                <p class="text-xs {{ $reminderOn ? 'text-green-600' : 'text-red-600' }}">
                                    {{ $reminderOn ? 'Reminder belajar dan tugas dikirim secara otomatis' : 'Semua reminder otomatis dinonaktifkan' }}
                                </p>
                            </div>
                        </div>
                        <div class="flex items-center gap-2 flex-shrink-0">
                            <span class="text-xs font-bold {{ $reminderOn ? 'text-green-600' : 'text-red-500' }}">
                                {{ $reminderOn ? 'ON' : 'OFF' }}
                            </span>
                            <button wire:click="toggleSetting('reminder_enabled')"
                                class="relative inline-flex h-8 w-16 cursor-pointer rounded-full border-2 border-transparent transition-colors duration-300 ease-in-out focus:outline-none focus:ring-2 focus:ring-cyan-500 focus:ring-offset-2 {{ $reminderOn ? 'bg-green-500' : 'bg-red-400' }}"
                                title="{{ $reminderOn ? 'Klik untuk nonaktifkan' : 'Klik untuk aktifkan' }}">
                                <span
                                    class="pointer-events-none inline-block h-7 w-7 transform rounded-full bg-white shadow-lg ring-0 transition duration-300 ease-in-out {{ $reminderOn ? 'translate-x-8' : 'translate-x-0' }}"></span>
                            </button>
                        </div>
                    </div>

                    {{-- Inactive Days --}}
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1.5">
                            Hari Tidak Aktif Sebelum Reminder
                        </label>
                        <div class="flex items-center gap-3">
                            <input type="number" wire:model.defer="settings.reminder_inactive_days" min="1" max="30"
                                class="w-24 px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-cyan-500 focus:border-cyan-500">
                            <span class="text-sm text-gray-500">hari</span>
                        </div>
                        <p class="text-xs text-gray-400 mt-1">Siswa akan diingatkan setelah tidak aktif selama X hari
                        </p>
                    </div>

                    {{-- Frequency --}}
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1.5">
                            Frekuensi Pengiriman Ulang
                        </label>
                        <div class="flex items-center gap-3">
                            <input type="number" wire:model.defer="settings.reminder_frequency_days" min="1" max="30"
                                class="w-24 px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-cyan-500 focus:border-cyan-500">
                            <span class="text-sm text-gray-500">hari sekali</span>
                        </div>
                        <p class="text-xs text-gray-400 mt-1">Jangan kirim reminder yang sama dalam X hari</p>
                    </div>

                    {{-- Send Time --}}
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1.5">
                            Jam Pengiriman
                        </label>
                        <input type="time" wire:model.defer="settings.reminder_send_time"
                            class="w-40 px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-cyan-500 focus:border-cyan-500">
                        <p class="text-xs text-gray-400 mt-1">Reminder dikirim setiap hari pada jam ini</p>
                    </div>

                    <button wire:click="saveReminderSettings"
                        class="w-full mt-2 px-4 py-2.5 bg-cyan-500 hover:bg-cyan-600 text-white text-sm font-medium rounded-lg transition-colors duration-200 flex items-center justify-center gap-2">
                        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />
                        </svg>
                        Simpan Pengaturan Reminder
                    </button>
                </div>
            </div>

            {{-- Info Card --}}
            <div class="bg-blue-50 border border-blue-100 rounded-xl p-5">
                <h4 class="text-sm font-semibold text-blue-900 flex items-center gap-2 mb-2">
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                    </svg>
                    Informasi
                </h4>
                <ul class="text-xs text-blue-800 space-y-1.5">
                    <li>• Reminder dikirim otomatis melalui <strong>scheduler</strong> setiap hari</li>
                    <li>• Pastikan cron job aktif: <code
                            class="bg-blue-100 px-1 rounded">* * * * * php artisan schedule:run</code></li>
                    <li>• Atau jalankan manual: <code
                            class="bg-blue-100 px-1 rounded">php artisan notifications:send-reminders</code></li>
                </ul>
            </div>
        </div>

    </div>
</div>