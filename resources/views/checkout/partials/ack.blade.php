{{-- Paket E (E1, item K3): pernyataan e-learning mandiri, wajib untuk kursus berbayar. Teks dari config/checkout.php. --}}
@if ($paid)
    <div>
        <label class="flex gap-3 items-start cursor-pointer min-h-[44px]">
            <input type="checkbox" name="elearning_ack" value="1" required @checked(old('elearning_ack'))
                class="mt-0.5 w-6 h-6 shrink-0 rounded border-line text-primary focus:ring-primary/30" data-elearning-ack>
            {{-- L-4: syarat pembelian memuat aturan masa akses (hanya bila courses.access_duration_days terisi). --}}
            <span class="text-[14px] lg:text-[15px] text-body leading-snug">{{ $ackText }}@if ($accessRule = \App\Support\ProgramClaims::accessRule($course ?? null))<span class="block mt-1 text-[13px] text-muted" data-access-rule>{{ $accessRule }}.</span>@endif</span>
        </label>
        @error('elearning_ack') <p class="text-red-600 text-[13px] mt-1" role="alert">{{ $message }}</p> @enderror
    </div>
@endif
