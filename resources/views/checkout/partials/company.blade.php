{{--
    Paket E (E7): bagian lipat "Dibayar oleh perusahaan / butuh invoice resmi?" di layar 1 (tamu). Data disimpan di TRANSAKSI,
    bukan di profil. LMS tidak menerbitkan invoice: permintaan diteruskan ke tim finance setelah lunas.
    Variabel: $inputClass.
--}}
@php
    $requested = (bool) old('invoice_requested');
    $hasCompanyError = $errors->hasAny(['company_name', 'company_npwp', 'company_address', 'billing_email']);
@endphp
<details class="rounded-xl border border-line bg-soft-gray/40" data-company-fold @if ($requested || $hasCompanyError) open @endif>
    <summary class="list-none [&::-webkit-details-marker]:hidden cursor-pointer min-h-[48px] px-4 py-2.5 flex items-center justify-between gap-2 font-bold text-ink text-[15px]">
        Dibayar oleh perusahaan / butuh invoice resmi?
        <span aria-hidden="true" class="text-primary text-[13px] font-extrabold">Isi data</span>
    </summary>
    <div class="px-4 pb-4 pt-1 space-y-4 border-t border-line">
        <label class="flex gap-3 items-start cursor-pointer min-h-[44px] pt-3">
            <input type="checkbox" name="invoice_requested" value="1" @checked($requested)
                class="mt-0.5 w-6 h-6 shrink-0 rounded border-line text-primary focus:ring-primary/30" data-invoice-toggle>
            <span class="text-[14px] lg:text-[15px] text-body leading-snug">Ya, saya butuh invoice resmi atas nama perusahaan. Invoice dikirim tim finance maks. 1×24 jam kerja setelah pembayaran.</span>
        </label>

        <div>
            <label for="company_name" class="block text-[14px] font-bold text-ink mb-1.5">Nama perusahaan</label>
            <input id="company_name" name="company_name" type="text" value="{{ old('company_name') }}" maxlength="160" autocomplete="organization" class="{{ $inputClass }}" @error('company_name') aria-invalid="true" @enderror>
            @error('company_name') <p class="text-red-600 text-[13px] mt-1" role="alert">{{ $message }}</p> @enderror
        </div>
        <div>
            <label for="company_npwp" class="block text-[14px] font-bold text-ink mb-1.5">NPWP</label>
            <input id="company_npwp" name="company_npwp" type="text" inputmode="numeric" value="{{ old('company_npwp') }}" maxlength="40" placeholder="15 atau 16 digit" class="{{ $inputClass }}" @error('company_npwp') aria-invalid="true" @enderror>
            <p class="text-[12px] text-muted mt-1">Boleh memakai titik dan strip.</p>
            @error('company_npwp') <p class="text-red-600 text-[13px] mt-1" role="alert">{{ $message }}</p> @enderror
        </div>
        <div>
            <label for="company_address" class="block text-[14px] font-bold text-ink mb-1.5">Alamat perusahaan</label>
            <textarea id="company_address" name="company_address" rows="3" maxlength="500" class="{{ $inputClass }} py-2.5" @error('company_address') aria-invalid="true" @enderror>{{ old('company_address') }}</textarea>
            @error('company_address') <p class="text-red-600 text-[13px] mt-1" role="alert">{{ $message }}</p> @enderror
        </div>
        <div>
            <label for="billing_email" class="block text-[14px] font-bold text-ink mb-1.5">Email penagihan (opsional)</label>
            <input id="billing_email" name="billing_email" type="email" value="{{ old('billing_email') }}" maxlength="255" autocomplete="off" placeholder="Kosong = email di atas" class="{{ $inputClass }}" @error('billing_email') aria-invalid="true" @enderror>
            @error('billing_email') <p class="text-red-600 text-[13px] mt-1" role="alert">{{ $message }}</p> @enderror
        </div>
    </div>
</details>
