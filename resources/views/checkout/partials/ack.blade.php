{{-- Paket E (E1, item K3): pernyataan e-learning mandiri, wajib untuk kursus berbayar. Teks dari config/checkout.php. --}}
@if ($paid)
    <div>
        <label class="flex gap-3 items-start cursor-pointer min-h-[44px]">
            <input type="checkbox" name="elearning_ack" value="1" required @checked(old('elearning_ack'))
                class="mt-0.5 w-6 h-6 shrink-0 rounded border-line text-primary focus:ring-primary/30" data-elearning-ack>
            <span class="text-[14px] lg:text-[15px] text-body leading-snug">{{ $ackText }}</span>
        </label>
        @error('elearning_ack') <p class="text-red-600 text-[13px] mt-1" role="alert">{{ $message }}</p> @enderror
    </div>
@endif
