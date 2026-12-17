{{--
    Paket E (E12): templat sertifikat e-learning 2 halaman (halaman 1 sertifikat, halaman 2 "Course Content").
    Dipakai HANYA untuk sertifikat yang isinya dibekukan saat terbit (certificates.content_snapshot) atau yang dibangun ulang dengan
    `certificates:reissue`. Sertifikat lama tetap memakai show.blade.php (tidak diubah) supaya PDF-nya tidak berubah.
    Html2Pdf tidak bisa mencetak "≥" dengan font bawaan: rentang predikat ditulis "85–100".
    Variabel: $certificate, $isValid, $isPdf, $validationUrl, $content (CertificateSnapshot::forCertificate).
--}}
<style type="text/css">
    .text-center {
        text-align: center;
    }

    .bold {
        font-weight: bold;
    }

    .italic {
        font-style: italic;
    }

    .uppercase {
        text-transform: uppercase;
    }

    .red-text {
        color: #8C1C1C;
    }

    .blue-text {
        color: #1e293b;
    }

    .gray-text {
        color: #64748b;
    }

    .box-placeholder {
        border: 1px solid #333;
        display: inline-block;
        /* background-color: #fff; */
    }

    /* Reset margins for consistent html2pdf rendering */
    h1,
    h3,
    p {
        margin: 0;
    }
</style>

<page backimg="{{ public_path('img/bg-sertif.png') }}" backimgx="0" backimgy="0" backimgw="297mm" backimgh="210mm"
    style="font-family: Arial, Helvetica, sans-serif;">

    @if($isValid && $certificate)
        {{-- Header --}}
        <div style="padding-top: 30px; text-align: center;">
            <!-- Top Box Placeholder -->
            <table align="center" style="width: 100%;">
                <tr>
                    <td align="center" style="padding-bottom: 20px;">
                        <div style="width: 100px; height: 100px;">
                            <img src="{{ public_path('img/trilogika.png') }}" class="logo" style="width:100px;">
                        </div>
                    </td>
                </tr>
            </table>

            <table align="center" style="width: 100%;">
                <tr>
                    <td align="center" style="padding-bottom: 5px;">
                        <h1 class="red-text bold uppercase" style="font-size: 28pt; margin: 0;">
                            CERTIFICATE
                        </h1>
                    </td>
                </tr>
                <tr>
                    <td align="center" class="bold" style="font-size: 14pt; color: #333; padding-bottom: 10px;">
                        {{ $certificate->certificate_code }}
                    </td>
                </tr>

                <tr>
                    <td align="center" style="padding-bottom: 15px;">
                        <p class="text-center italic gray-text" style="font-size: 12pt; margin: 0;">
                            This certificate is awarded to
                        </p>
                    </td>
                </tr>

                <tr>
                    <td align="center" style="padding-bottom: 15px;">
                        <h1 class="text-center bold blue-text" style="font-size: 30pt; margin: 0;">
                            {{ $certificate->user?->name }}
                        </h1>
                    </td>
                </tr>

                <tr>
                    <td align="center" style="padding-bottom: 15px;">
                        <p class="text-center italic gray-text" style="font-size: 12pt; margin: 0;">
                            For successfully completing the self-paced e-learning course titled
                        </p>
                    </td>
                </tr>

                <tr>
                    <td align="center" style="padding-bottom: 15px;">
                        <h1 class="text-center bold blue-text" style="font-size: 20pt; margin: 0;">
                            {{ $certificate->course?->title }}
                        </h1>
                    </td>
                </tr>

                <tr>
                    <td align="center" style="padding-bottom: 5px;">
                        <p class="text-center italic gray-text" style="font-size: 12pt; margin: 0;">
                            With Results,
                        </p>
                    </td>
                </tr>

                <tr>
                    <td align="center" style="padding-bottom: 30px;">
                        <h3 class="text-center bold blue-text" style="font-size: 18pt; margin: 0;">
                            "{{ $certificate->grade }}"
                        </h3>
                    </td>
                </tr>

                <tr>
                    <td align="center">
                        <p class="text-center italic gray-text" style="font-size: 12pt; margin: 0;">
                            Yogyakarta, {{ $certificate->issued_at->translatedFormat('d F Y') }}
                        </p>
                    </td>
                </tr>

            </table>
        </div>

        {{-- Footer --}}
        <div style="position: absolute; bottom: 85px; left: 0; width: 100%;">
            <table style="width: 100%; border-collapse: collapse;">
                <tr>
                    {{-- Left: Stacked Boxes --}}
                    <td align="center" style="width: 33%; vertical-align: bottom;">
                        <table align="center">
                            <tr>
                                <td style="padding-bottom: 10px;">
                                    <img src="{{ public_path('img/lalpk-akre.png') }}" class="lalpk" style="width:120px;">
                                </td>
                            </tr>
                            <tr>
                                <td>
                                    <img src="{{ public_path('img/qr-3logika.png') }}" class="lpk-qr" style="width:120px;">
                                </td>
                            </tr>
                        </table>
                    </td>

                    {{-- Center: Signature --}}
                    <td align="center" style="width: 34%; vertical-align: bottom;">
                        <img src="{{ public_path('img/ttd.png') }}" class="lpk-qr" style="width:140px;">
                        <p style="font-weight: bold; font-size: 12pt; color: #1e293b; margin: 0; padding-bottom: 5px;">
                            Fawwaz Chaidir, S.Psi.
                        </p>
                        <p style="font-size: 12pt; color: #64748b; margin: 0;">
                            Direktur Utama
                        </p>
                    </td>

                    {{-- Right: QR Code --}}
                    <td align="center" style="width: 33%; vertical-align: bottom;">

                        @if(isset($isPdf) && $isPdf)
                            {{-- Paket D2: PNG digambar dengan GD (App\Support\QrPng), tanpa imagick. Html2Pdf tidak bisa memakai
                                 data URI SVG. Ukuran 90px sudah termasuk zona tenang putih di dalam gambar. --}}
                            <img src="{{ \App\Support\QrPng::dataUri($validationUrl ?? route('certificate.validate', $certificate->uuid)) }}"
                                style="width: 90px; height: 90px;">
                        @else
                            {{-- Halaman web: SVG (format bawaan simple-qrcode), tidak butuh imagick. --}}
                            {!! QrCode::size(80)->color(30, 41, 59)->generate(route('certificate.validate', $certificate->uuid)) !!}
                        @endif

                        <p style="font-size: 8pt; color: #94a3b8; text-transform: uppercase; margin: 0; padding-top: 5px;">
                            SCAN FOR VALIDATION
                        </p>
                    </td>
                </tr>
            </table>
        </div>
    @endif

</page>

@if($isValid && $certificate && !empty($content))
    @php
        $score = $certificate->final_score !== null ? \App\Models\CourseGrade::formatScore($certificate->final_score) : null;
        $scale = \App\Models\CourseGrade::scale();
        $onScale = in_array($certificate->grade, array_column($scale, 0), true);
    @endphp
    <page backimg="{{ public_path('img/bg-sertif.png') }}" backimgx="0" backimgy="0" backimgw="297mm" backimgh="210mm"
        backtop="26mm" backbottom="24mm" backleft="24mm" backright="24mm" style="font-family: Arial, Helvetica, sans-serif;">

        <table style="width: 100%;">
            <tr>
                <td style="width: 15%; vertical-align: middle;">
                    <img src="{{ public_path('img/trilogika.png') }}" style="width: 60px;">
                </td>
                <td style="width: 85%; vertical-align: middle;">
                    <h1 class="red-text bold uppercase" style="font-size: 18pt; margin: 0;">Course Content</h1>
                    <p class="gray-text" style="font-size: 10pt; margin: 2px 0 0 0;">
                        {{ $certificate->certificate_code }} &nbsp;|&nbsp; {{ $certificate->user?->name }}
                    </p>
                </td>
            </tr>
        </table>

        <p class="blue-text bold" style="font-size: 12pt; margin: 12px 0 2px 0;">{{ $certificate->course?->title }}</p>
        @if(!empty($content['material_basis']))
            <p class="gray-text" style="font-size: 9.5pt; margin: 0 0 8px 0;">
                <span class="bold">Dasar Materi (Based on):</span> {{ $content['material_basis'] }}
            </p>
        @endif

        <table style="width: 100%; border-collapse: collapse; font-size: 10pt; margin-top: 6px;">
            <tr>
                <th style="width: 7%; text-align: left; padding: 5px 4px; border-bottom: 1px solid #8C1C1C; color: #8C1C1C;">No.</th>
                <th style="width: 73%; text-align: left; padding: 5px 4px; border-bottom: 1px solid #8C1C1C; color: #8C1C1C;">Module</th>
                <th style="width: 20%; text-align: left; padding: 5px 4px; border-bottom: 1px solid #8C1C1C; color: #8C1C1C;">Status</th>
            </tr>
            @foreach($content['modules'] as $i => $module)
                <tr>
                    <td style="padding: 4px; border-bottom: 1px solid #e2e8f0; vertical-align: top;">{{ $i + 1 }}</td>
                    <td style="padding: 4px; border-bottom: 1px solid #e2e8f0; vertical-align: top;">
                        <span class="blue-text">{{ $module['title'] }}</span>
                        @if(!empty($module['title_en']))
                            <br><span class="gray-text italic" style="font-size: 9pt;">{{ $module['title_en'] }}</span>
                        @endif
                    </td>
                    <td style="padding: 4px; border-bottom: 1px solid #e2e8f0; vertical-align: top; color: #15803d;">Completed</td>
                </tr>
            @endforeach
        </table>

        <table style="width: 100%; margin-top: 14px; font-size: 10pt;">
            <tr>
                <td style="width: 70%; vertical-align: top;">
                    <p class="blue-text" style="margin: 0 0 3px 0;"><span class="bold">Final score:</span> {{ $score ?? '-' }}</p>
                    <p class="blue-text" style="margin: 0 0 3px 0;"><span class="bold">Result:</span> {{ $certificate->grade }}</p>
                    @if($onScale)
                        <p class="gray-text" style="margin: 0 0 3px 0; font-size: 9pt;">
                            @foreach($scale as $row){{ $row[0] }} {{ $row[1] }}@if(!$loop->last) &nbsp;|&nbsp; @endif @endforeach
                        </p>
                    @endif
                    <p class="blue-text" style="margin: 0;"><span class="bold">Format:</span> {{ $content['format'] }}</p>
                </td>
                <td style="width: 30%; text-align: center; vertical-align: top;">
                    @if(isset($isPdf) && $isPdf)
                        <img src="{{ \App\Support\QrPng::dataUri($validationUrl ?? route('certificate.validate', $certificate->uuid)) }}" style="width: 80px; height: 80px;">
                    @else
                        {!! QrCode::size(80)->color(30, 41, 59)->generate(route('certificate.validate', $certificate->uuid)) !!}
                    @endif
                    <p style="font-size: 7.5pt; color: #94a3b8; text-transform: uppercase; margin: 0; padding-top: 3px;">SCAN FOR VALIDATION</p>
                </td>
            </tr>
        </table>
    </page>
@endif
