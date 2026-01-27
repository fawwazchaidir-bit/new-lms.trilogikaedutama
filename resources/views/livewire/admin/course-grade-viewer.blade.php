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

    <div class="flex items-center justify-between mb-6">
        <div>
            <h2 class="text-xl font-bold text-gray-900">Nilai Peserta: {{ $course->title }}</h2>
            <p class="text-sm text-gray-500">Lihat dan kelola nilai semua peserta</p>
        </div>
        <button wire:click="recalculateAll" wire:confirm="Hitung ulang nilai semua peserta?" 
            class="px-4 py-2 bg-indigo-600 text-white rounded-lg text-sm font-medium hover:bg-indigo-700 transition flex items-center gap-2">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"></path></svg>
            Hitung Ulang Semua
        </button>
    </div>

    <!-- Stats Cards -->
    <div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-6">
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
    </div>

    <!-- Filters -->
    <div class="bg-white border border-gray-200 rounded-xl p-4 mb-4">
        <div class="flex flex-col md:flex-row gap-4">
            <div class="flex-1">
                <input type="text" wire:model.live.debounce.300ms="search" 
                    class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500"
                    placeholder="Cari nama atau email...">
            </div>
            <div>
                <select wire:model.live="gradeFilter" class="border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500">
                    <option value="all">Semua</option>
                    <option value="passed">Lulus</option>
                    <option value="failed">Tidak Lulus</option>
                    <option value="Kompeten">Kompeten</option>
                    <option value="Sangat Baik">Sangat Baik</option>
                    <option value="Baik">Baik</option>
                    <option value="Cukup">Cukup</option>
                    <option value="Tidak Kompeten">Tidak Kompeten</option>
                </select>
            </div>
        </div>
    </div>

    <!-- Grades Table -->
    <div class="bg-white border border-gray-200 rounded-xl overflow-hidden">
        <table class="min-w-full divide-y divide-gray-200">
            <thead class="bg-gray-50">
                <tr>
                    <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Peserta</th>
                    <th class="px-4 py-3 text-center text-xs font-medium text-gray-500 uppercase">Quiz Avg</th>
                    <th class="px-4 py-3 text-center text-xs font-medium text-gray-500 uppercase">Post-Test</th>
                    <th class="px-4 py-3 text-center text-xs font-medium text-gray-500 uppercase">Nilai Akhir</th>
                    <th class="px-4 py-3 text-center text-xs font-medium text-gray-500 uppercase">Grade</th>
                    <th class="px-4 py-3 text-center text-xs font-medium text-gray-500 uppercase">Status</th>
                    <th class="px-4 py-3 text-center text-xs font-medium text-gray-500 uppercase">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-200">
                @forelse($grades as $grade)
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-3">
                            <div class="flex items-center gap-3">
                                <div class="w-8 h-8 rounded-full bg-indigo-100 flex items-center justify-center text-indigo-600 font-medium text-sm">
                                    {{ strtoupper(substr($grade->user->name, 0, 1)) }}
                                </div>
                                <div>
                                    <p class="text-sm font-medium text-gray-900">{{ $grade->user->name }}</p>
                                    <p class="text-xs text-gray-500">{{ $grade->user->email }}</p>
                                </div>
                            </div>
                        </td>
                        <td class="px-4 py-3 text-center text-sm text-gray-900">{{ number_format($grade->quiz_avg_score, 1) }}</td>
                        <td class="px-4 py-3 text-center text-sm text-gray-900">{{ number_format($grade->post_test_score, 1) }}</td>
                        <td class="px-4 py-3 text-center">
                            <span class="text-lg font-bold text-gray-900">{{ number_format($grade->final_score, 1) }}</span>
                        </td>
                        <td class="px-4 py-3 text-center">
                            <span class="px-2 py-1 text-xs font-medium rounded-full
                                @if($grade->grade === 'Kompeten') bg-green-100 text-green-800
                                @elseif($grade->grade === 'Sangat Baik') bg-blue-100 text-blue-800
                                @elseif($grade->grade === 'Baik') bg-cyan-100 text-cyan-800
                                @elseif($grade->grade === 'Cukup') bg-yellow-100 text-yellow-800
                                @else bg-red-100 text-red-800
                                @endif">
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
                            <button wire:click="recalculateOne({{ $grade->user_id }})" class="text-indigo-600 hover:text-indigo-800 text-xs">
                                Hitung Ulang
                            </button>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="px-4 py-8 text-center text-gray-500">
                            Belum ada data nilai.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="mt-4">
        {{ $grades->links() }}
    </div>
</div>
