<div class="py-6">
    @if (session()->has('success'))
        <div class="mb-4 p-3 bg-green-100 text-green-700 rounded-lg text-sm">
            {{ session('success') }}
        </div>
    @endif

    <a href="{{ route('admin.courses.index') }}" class="inline-flex items-center text-indigo-600 mb-4 hover:underline">
        <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"></path>
        </svg>
        Kembali ke Courses
    </a>

    <div class="flex flex-col max-lg:gap-3 lg:flex-row lg:items-center lg:justify-between mb-6">
        <div>
            <h2 class="text-xl font-bold text-gray-900">Nilai Peserta: {{ $course->title }}</h2>
            <p class="text-sm text-gray-500">Lihat dan kelola nilai semua peserta</p>
        </div>
        <button wire:click="recalculateAll" wire:confirm="Hitung ulang nilai semua peserta? Peserta yang sudah punya sertifikat dilewati (predikat mereka tidak diubah)." 
            class="px-4 py-2 bg-indigo-600 text-white rounded-lg text-sm font-medium hover:bg-indigo-700 transition flex items-center gap-2">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"></path></svg>
            Hitung Ulang Semua
        </button>
    </div>

    <!-- Stats Cards -->
    <div class="grid grid-cols-2 md:grid-cols-4 {{ $hasPreTest ? 'lg:grid-cols-6' : '' }} gap-4 mb-6">
        <div class="bg-white border border-gray-200 rounded-xl p-4">
            <p class="text-sm text-gray-500">Total Dinilai</p>
            <p class="text-2xl font-bold text-gray-900">{{ $stats['total'] }}</p>
        </div>
        <div class="bg-white border border-gray-200 rounded-xl p-4">
            <p class="text-sm text-gray-500">Lulus</p>
            <p class="text-2xl font-bold text-green-600">{{ $stats['passed'] }}</p>
        </div>
        <div class="bg-white border border-gray-200 rounded-xl p-4">
            <p class="text-sm text-gray-500">Tidak Lulus</p>
            <p class="text-2xl font-bold text-red-600">{{ $stats['failed'] }}</p>
        </div>
        <div class="bg-white border border-gray-200 rounded-xl p-4">
            <p class="text-sm text-gray-500">Rata-rata</p>
            <p class="text-2xl font-bold text-indigo-600">{{ number_format($stats['avg_score'], 1) }}</p>
        </div>
        @if($hasPreTest)
            <div class="bg-white border border-blue-200 rounded-xl p-4">
                <p class="text-sm text-blue-500">Avg Pre-Test</p>
                <p class="text-2xl font-bold text-blue-600">{{ $stats['avg_pretest'] !== null ? number_format($stats['avg_pretest'], 1) : '-' }}</p>
                <p class="text-xs text-gray-400">{{ $stats['pretest_count'] ?? 0 }} peserta</p>
            </div>
            <div class="bg-white border border-emerald-200 rounded-xl p-4">
                <p class="text-sm text-emerald-500">Avg Gain</p>
                <p class="text-2xl font-bold {{ ($stats['avg_gain'] ?? 0) > 0 ? 'text-emerald-600' : 'text-gray-600' }}">{{ ($stats['avg_gain'] !== null) ? (($stats['avg_gain'] > 0 ? '+' : '') . number_format($stats['avg_gain'], 1)) : '-' }}</p>
                <p class="text-xs text-gray-400">Post - Pre</p>
            </div>
        @endif
    </div>

    <!-- Filters -->
    <div class="bg-white border border-gray-200 rounded-xl p-4 mb-4">
        <div class="flex flex-col md:flex-row gap-4">
            <div class="flex-1">
                <input wire:model.live.debounce.300ms="search" type="search" name="cari-peserta-nilai" autocomplete="off" autocapitalize="none" spellcheck="false" 
                    class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500"
                    placeholder="Cari nama atau email...">
            </div>
            <div>
                <select wire:model.live="gradeFilter" class="border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500">
                    <option value="all">Semua</option>
                    <option value="passed">Lulus</option>
                    <option value="failed">Tidak Lulus</option>
                    <option value="Very Good">Very Good (85–100)</option>
                    <option value="Good">Good (70–84)</option>
                    <option value="Sufficient">Sufficient (60–69)</option>
                    <option value="Belum memenuhi">Belum memenuhi (&lt; 60)</option>
                    <option value="legacy">Predikat lama (sebelum E12)</option>
                </select>
            </div>
        </div>
    </div>

    <!-- Grades Table -->
    {{-- L-16d (T14): tabel selebar 844-996 px dulu terpotong diam-diam oleh overflow-hidden (kolom Grade, Status, Aksi tak terjangkau di HP).
         Pembungkus overflow-x-auto di DALAM kotak ber-sudut-bulat membuatnya dapat digulir; kolom Peserta menempel di bawah lg. --}}
    <div class="bg-white border border-gray-200 rounded-xl overflow-hidden">
        <div class="overflow-x-auto">
        <table class="min-w-full divide-y divide-gray-200">
            <thead class="bg-gray-50">
                <tr>
                    <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase max-lg:sticky max-lg:left-0 max-lg:z-[1] max-lg:bg-gray-50 max-lg:shadow-[2px_0_4px_-2px_rgba(0,0,0,0.15)]">Peserta</th>
                    @if($hasPreTest)
                        <th class="px-4 py-3 text-center text-xs font-medium text-blue-500 uppercase">Pre-Test</th>
                    @endif
                    <th class="px-4 py-3 text-center text-xs font-medium text-gray-500 uppercase">Quiz Avg</th>
                    <th class="px-4 py-3 text-center text-xs font-medium text-gray-500 uppercase">Post-Test</th>
                    @if($hasPreTest)
                        <th class="px-4 py-3 text-center text-xs font-medium text-emerald-500 uppercase">Gain</th>
                    @endif
                    <th class="px-4 py-3 text-center text-xs font-medium text-gray-500 uppercase">Nilai Akhir</th>
                    <th class="px-4 py-3 text-center text-xs font-medium text-gray-500 uppercase">Grade</th>
                    <th class="px-4 py-3 text-center text-xs font-medium text-gray-500 uppercase">Status</th>
                    <th class="px-4 py-3 text-center text-xs font-medium text-gray-500 uppercase">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-200">
                @forelse($grades as $grade)
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-3 max-lg:sticky max-lg:left-0 max-lg:z-[1] max-lg:bg-white max-lg:shadow-[2px_0_4px_-2px_rgba(0,0,0,0.15)]">
                            <div class="flex items-center gap-3 max-lg:max-w-[9rem]">
                                <div class="w-8 h-8 rounded-full bg-indigo-100 flex items-center justify-center text-indigo-600 font-medium text-sm max-lg:flex-shrink-0">
                                    {{ mb_strtoupper(mb_substr($grade->user->name, 0, 1)) }}
                                </div>
                                <div class="max-lg:min-w-0">
                                    <p class="text-sm font-medium text-gray-900 max-lg:break-words">{{ $grade->user->name }}</p>
                                    <p class="text-xs text-gray-500 max-lg:break-all">{{ $grade->user->email }}</p>
                                </div>
                            </div>
                        </td>
                        @if($hasPreTest)
                            @php
                                $preScore = $preTestScores[$grade->user_id] ?? null;
                                $gain = ($preScore !== null && $grade->post_test_score > 0) ? round($grade->post_test_score - $preScore, 1) : null;
                            @endphp
                            <td class="px-4 py-3 text-center text-sm">
                                @if($preScore !== null)
                                    <span class="text-blue-600 font-medium">{{ number_format($preScore, 1) }}</span>
                                @else
                                    <span class="text-gray-300">-</span>
                                @endif
                            </td>
                        @endif
                        <td class="px-4 py-3 text-center text-sm text-gray-900">{{ number_format($grade->quiz_avg_score, 1) }}</td>
                        <td class="px-4 py-3 text-center text-sm text-gray-900">
                            {{ number_format($grade->post_test_score, 1) }}
                            @if(!empty($moduleScores[$grade->user_id]))
                                <div class="mt-1 flex flex-wrap justify-center gap-1">
                                    @foreach($moduleScores[$grade->user_id] as $row)
                                        <span class="px-1.5 py-0.5 rounded text-[10px] bg-gray-100 text-gray-700"
                                            title="{{ $row['title'] }}: {{ $row['earned'] }}/{{ $row['total'] }} poin">
                                            {{ \Illuminate\Support\Str::limit($row['title'], 14) }} {{ number_format($row['percent'], 0) }}%
                                        </span>
                                    @endforeach
                                </div>
                            @endif
                        </td>
                        @if($hasPreTest)
                            <td class="px-4 py-3 text-center text-sm">
                                @if($gain !== null)
                                    <span class="font-semibold {{ $gain > 0 ? 'text-emerald-600' : ($gain < 0 ? 'text-red-600' : 'text-gray-500') }}">
                                        {{ $gain > 0 ? '+' : '' }}{{ number_format($gain, 1) }}
                                    </span>
                                @else
                                    <span class="text-gray-300">-</span>
                                @endif
                            </td>
                        @endif
                        <td class="px-4 py-3 text-center">
                            <span class="text-lg font-bold text-gray-900">{{ number_format($grade->final_score, 1) }}</span>
                        </td>
                        <td class="px-4 py-3 text-center">
                            @php
                                // Predikat lama (sebelum E12) tetap tampil dengan warna yang sesuai; model yang memetakannya ke nama warna.
                                $tone = ['green' => 'bg-green-100 text-green-800', 'blue' => 'bg-blue-100 text-blue-800', 'cyan' => 'bg-cyan-100 text-cyan-800', 'yellow' => 'bg-yellow-100 text-yellow-800', 'red' => 'bg-red-100 text-red-800'][$grade->badgeTone()];
                            @endphp
                            <span class="px-2 py-1 text-xs font-medium rounded-full {{ $tone }}">
                                {{ $grade->grade }}
                            </span>
                        </td>
                        <td class="px-4 py-3 text-center">
                            @if($grade->passed)
                                <span class="px-2 py-1 text-xs font-medium rounded-full bg-green-100 text-green-800">Lulus</span>
                            @else
                                <span class="px-2 py-1 text-xs font-medium rounded-full bg-red-100 text-red-800">Tidak Lulus</span>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-center">
                            <button wire:click="recalculateOne({{ $grade->user_id }})" class="text-indigo-600 hover:text-indigo-800 text-xs max-lg:min-h-11 max-lg:px-3">
                                Hitung Ulang
                            </button>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="{{ $hasPreTest ? 9 : 7 }}" class="px-4 py-8 text-center text-gray-500">
                            Belum ada data nilai.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
        </div>
    </div>

    <div class="mt-4">
        {{ $grades->links() }}
    </div>
</div>
